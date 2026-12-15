<?php

namespace IMathAS\assess2\questions;

/**
 * Scopes a question writer's CSS to their question. For a question whose
 * HTML is sanitized, the result is safe to put on the page in a <style>
 * block.
 *
 * This doesn't edit the CSS in place. It tokenizes it the way a browser
 * does, and writes a new style sheet holding only what it understood:
 *  - style rules, each selector under the question's wrapper (the prefix,
 *    like .qscope3). A leading html, body, :root or the prefix itself means
 *    the wrapper. Rules that hold other rules (CSS nesting) are dropped.
 *    So are selectors that could match on what's outside the wrapper: ones
 *    that reach its siblings, and ones with combinators inside :is(),
 *    :where(), :not() and the like, which are matched against the whole
 *    page (see bracketsOk).
 *  - @media, @supports, @container and @layer blocks, scoped the same way.
 *  - @keyframes, renamed to be the question's own, along with the animation
 *    and animation-name declarations that use them. (Not renamed if asked:
 *    a script that sets an animation needs the name the writer gave it.)
 * Everything else is dropped, including @import and @font-face.
 *
 * For CSS that's on the page with the rest of it, the declarations that
 * could take the question out of its place are dropped too, as
 * imas_filter_style_attr does for style attributes (see declarationOk).
 *
 * So nothing depends on finding the bad parts of the CSS: a rule is only
 * written with the prefix in front of it, and only from tokens that can't
 * end the rule early or start another. The text it's written with also can't
 * hold anything the later steps on the question text act on: [AB0] style
 * placeholders, `math`, tags or entities.
 */
class CssScoper
{
    const MAX_DEPTH = 8;
    const GROUP_RULES = array('media', 'supports', 'container', 'layer');
    // token types that can't be in a selector or an at-rule's prelude
    const NOT_IN_PRELUDE = array('{', '}', ';', 'bad', 'url', 'at');
    // token types that can't be in a block of declarations
    const NOT_IN_BLOCK = array('{', '}', 'bad', 'at');
    // selector functions that take a position, like 2n+1
    const NTH_FNS = array('nth-child', 'nth-last-child', 'nth-of-type', 'nth-last-of-type', 'nth-col', 'nth-last-col');
    // the ones that can also take selectors: 2n+1 of .x
    const NTH_OF_FNS = array('nth-child', 'nth-last-child');
    const WS = " \t\n\r\f";
    const NEWLINE = "\n\r\f";

    private $prefix;        // .qscope3
    private $cls;           // qscope3
    private $rename;        // whether keyframes are renamed
    private $limit;         // whether to drop overlay declarations
    private $kfnames = [];  // keyframes name => the name it's written with

    /**
     * @param string $css     The contents of a <style> block
     * @param string $prefix  A class selector, like .qscope3
     * @param bool $renameKeyframes  Whether to give keyframes names of the
     *   question's own. Without it, they can replace others on the page
     *   that have the same name.
     * @param bool $limitPositioning  Whether to drop declarations that could
     *   put the question over the rest of the page (see declarationOk).
     *   Only safe to turn off where the question can't reach the page: in
     *   the question sandbox, or for an owner trusted with scripts on it.
     * @return string The scoped CSS. May be empty.
     */
    public static function scope(string $css, string $prefix, bool $renameKeyframes = true,
        bool $limitPositioning = true): string
    {
        if (!preg_match('/^\.[A-Za-z_][\w\-]*$/', $prefix)) {
            return '';
        }
        $scoper = new self($prefix, $renameKeyframes, $limitPositioning);
        $toks = $scoper->tokenize($css);
        $scoper->findKeyframes($toks);
        return $scoper->rules($toks, 0);
    }

    private function __construct(string $prefix, bool $renameKeyframes, bool $limitPositioning)
    {
        $this->prefix = $prefix;
        $this->cls = substr($prefix, 1);
        $this->rename = $renameKeyframes;
        $this->limit = $limitPositioning;
    }

    /*
     * Tokenizer. A token is [type, text], plus the name for id, fn and at:
     *   ws    whitespace, or a comment
     *   str   a string, rewritten with anything unusual hex escaped
     *   url   an unquoted url(), rewritten as a quoted one
     *   id    an identifier                  fn   a function's name and its (
     *   at    an at-keyword, like @media     bad  what a rule can't be kept with
     *   { } ( ) [ ] ; , :  themselves        d    anything else
     */

    private function tokenize(string $css): array
    {
        $css = str_replace("\0", '', $css);
        $n = strlen($css);
        $toks = [];
        $i = 0;
        while ($i < $n) {
            $c = $css[$i];
            if ($c === '/' && ($css[$i + 1] ?? '') === '*') {
                // comments split tokens, so one becomes a space, not nothing
                $end = strpos($css, '*/', $i + 2);
                $i = ($end === false) ? $n : $end + 2;
                $this->addWs($toks);
            } else if (strpos(self::WS, $c) !== false) {
                $i += strspn($css, self::WS, $i);
                $this->addWs($toks);
            } else if ($c === '"' || $c === "'") {
                $toks[] = $this->readString($css, $i, $n);
            } else if (substr($css, $i, 4) === '<!--' || substr($css, $i, 3) === '-->') {
                // HTML comment marks, which CSS ignores around rules
                $i += ($c === '<') ? 4 : 3;
                $this->addWs($toks);
            } else if ($c >= '0' && $c <= '9') {
                // a number and its unit: 1url( is not a url
                $len = strspn($css, '0123456789.', $i);
                $text = substr($css, $i, $len);
                $i += $len;
                if ($this->startsIdent($css, $i, $n)) {
                    $text .= $this->readName($css, $i, $n)[0];
                }
                $toks[] = ['d', $text];
            } else if ($c === '#') {
                $i++;
                $toks[] = ['d', '#' . $this->readName($css, $i, $n)[0]];
            } else if ($c === '@') {
                $i++;
                if ($this->startsIdent($css, $i, $n)) {
                    list($raw, $name) = $this->readName($css, $i, $n);
                    $toks[] = ['at', '@' . $raw, strtolower($name)];
                } else {
                    $toks[] = ['d', '@'];
                }
            } else if ($this->startsIdent($css, $i, $n)) {
                list($raw, $name) = $this->readName($css, $i, $n);
                if ($i < $n && $css[$i] === '(') {
                    $i++;
                    $name = strtolower($name);
                    if ($name !== 'url') {
                        $toks[] = ['fn', $raw . '(', $name];
                    } else {
                        $j = $i + strspn($css, self::WS, $i);
                        if ($j < $n && ($css[$j] === '"' || $css[$j] === "'")) {
                            $toks[] = ['fn', 'url(', $name];
                        } else {
                            $toks[] = ['url', $this->readUrl($css, $i, $n)];
                        }
                    }
                } else {
                    $toks[] = ['id', $raw, $name];
                }
            } else if ($c === '<') {
                // never "<" and a name: that could look like a tag later
                $iseq = (($css[$i + 1] ?? '') === '=');
                $toks[] = ['d', $iseq ? '<=' : '< '];
                $i += $iseq ? 2 : 1;
            } else if ($c === '\\') {
                // not an escape (those start an identifier): it's before a
                // newline, or the last character
                $i++;
                $this->addWs($toks);
            } else if ($c === '[') {
                // never "[" and a name: that could look like a placeholder
                $toks[] = ['[', '[ '];
                $i++;
            } else if (strpos('{}()];,:', $c) !== false) {
                $toks[] = [$c, $c];
                $i++;
            } else if ($c === '`' || $c === '&' || ord($c) < 0x20 || $c === "\x7f") {
                $toks[] = ['bad', ''];
                $i++;
            } else {
                $toks[] = ['d', $c];
                $i++;
            }
        }
        return $toks;
    }

    private function addWs(array &$toks): void
    {
        if (!$toks || end($toks)[0] !== 'ws') {
            $toks[] = ['ws', ' '];
        }
    }

    private function isNameStart(string $c): bool
    {
        return $c !== '' && (ctype_alpha($c) || $c === '_' || ord($c) >= 0x80);
    }

    private function isEscape(string $css, int $i, int $n): bool
    {
        return $i + 1 < $n && $css[$i] === '\\' && strpos(self::NEWLINE, $css[$i + 1]) === false;
    }

    private function startsIdent(string $css, int $i, int $n): bool
    {
        if ($i >= $n) {
            return false;
        }
        if ($css[$i] === '-') {
            $next = $css[$i + 1] ?? '';
            return $next === '-' || $this->isNameStart($next) || $this->isEscape($css, $i + 1, $n);
        }
        return $this->isNameStart($css[$i]) || $this->isEscape($css, $i, $n);
    }

    /**
     * Read a name from $i on. Returns it as it'll be written, with escapes as
     * hex escapes, and with the escapes decoded, for comparing. Either may
     * be empty.
     */
    private function readName(string $css, int &$i, int $n): array
    {
        $raw = '';
        $name = '';
        while ($i < $n) {
            $c = $css[$i];
            if ($this->isNameStart($c) || ($c >= '0' && $c <= '9') || $c === '-') {
                $raw .= $c;
                $name .= $c;
                $i++;
            } else if ($this->isEscape($css, $i, $n)) {
                list($esc, $chr) = $this->readEscape($css, $i, $n);
                $raw .= $esc;
                $name .= $chr;
            } else {
                break;
            }
        }
        return [$raw, $name];
    }

    /**
     * Read the escape at $i (a backslash). Returns it as a hex escape, and
     * the character it's for (? if it's not ASCII).
     */
    private function readEscape(string $css, int &$i, int $n): array
    {
        $i++;
        $c = $css[$i];
        if (ctype_xdigit($c)) {
            $len = strspn($css, '0123456789abcdefABCDEF', $i, 6);
            $cp = hexdec(substr($css, $i, $len));
            $i += $len;
            // one whitespace after it is part of the escape
            if (substr($css, $i, 2) === "\r\n") {
                $i += 2;
            } else if ($i < $n && strpos(self::WS, $css[$i]) !== false) {
                $i++;
            }
            if ($cp === 0 || $cp > 0x10FFFF || ($cp >= 0xD800 && $cp <= 0xDFFF)) {
                $cp = 0xFFFD;
            }
            return [sprintf('\\%x ', $cp), $cp < 0x80 ? chr($cp) : '?'];
        }
        $i++;
        if (ord($c) >= 0x80) {
            // the rest of the character's bytes follow, as they are
            return [$c, $c];
        }
        return [sprintf('\\%x ', ord($c)), $c];
    }

    /**
     * A character of a string as it'll be written: itself if it's plain,
     * else a hex escape.
     */
    private function stringChar(string $c): string
    {
        if (ctype_alnum($c) || ord($c) >= 0x80 || strpos(' _.,:;!?#%*+/=@^|~()]-', $c) !== false) {
            return $c;
        }
        return sprintf('\\%x ', ord($c));
    }

    private function readString(string $css, int &$i, int $n): array
    {
        $q = $css[$i];
        $out = '';
        $i++;
        while ($i < $n) {
            $c = $css[$i];
            if ($c === $q) {
                $i++;
                break;
            }
            if (strpos(self::NEWLINE, $c) !== false) {
                return ['bad', '']; // unclosed: the string ends before the newline
            }
            if ($c !== '\\') {
                $out .= $this->stringChar($c);
                $i++;
            } else if ($i + 1 >= $n) {
                $i++;
            } else if (strpos(self::NEWLINE, $css[$i + 1]) !== false) {
                // an escaped newline continues the string on the next line
                $i += (substr($css, $i + 1, 2) === "\r\n") ? 3 : 2;
            } else {
                $out .= $this->readEscape($css, $i, $n)[0];
            }
        }
        return ['str', '"' . $out . '"'];
    }

    /**
     * Read an unquoted url's address, from after "url(" through its ")".
     * Returns it as a quoted url, or an empty url if it isn't a valid one.
     */
    private function readUrl(string $css, int &$i, int $n): string
    {
        $start = $i;
        while ($i < $n && $css[$i] !== ')') {
            $i += ($css[$i] === '\\') ? 2 : 1;
        }
        $i = min($i, $n);
        $addr = trim(substr($css, $start, $i - $start), self::WS);
        if ($i < $n) {
            $i++;
        }
        if (preg_match('/[\s"\'()\\\\\x00-\x20\x7f]/', $addr)) {
            return 'url()';
        }
        $out = '';
        for ($k = 0, $len = strlen($addr); $k < $len; $k++) {
            $out .= $this->stringChar($addr[$k]);
        }
        return 'url("' . $out . '")';
    }

    /*
     * Parser. Works on lists of tokens: the style sheet's, then each block's.
     */

    /**
     * Take tokens from $pos up to one of the $stops types that's not inside
     * brackets, and move $pos past it.
     *
     * @return array [the tokens, the stop type found (null if none),
     *                whether their brackets all match]
     */
    private function collect(array $toks, int &$pos, array $stops): array
    {
        $out = [];
        $stack = [];
        $ok = true;
        $stop = null;
        $n = count($toks);
        while ($pos < $n) {
            $tok = $toks[$pos++];
            $type = $tok[0];
            if (!$stack && in_array($type, $stops, true)) {
                $stop = $type;
                break;
            }
            if ($type === '(' || $type === 'fn') {
                $stack[] = ')';
            } else if ($type === '[') {
                $stack[] = ']';
            } else if ($type === '{') {
                $stack[] = '}';
            } else if ($type === ')' || $type === ']' || $type === '}') {
                if ($stack && end($stack) === $type) {
                    array_pop($stack);
                } else {
                    $ok = false;
                }
            }
            $out[] = $tok;
        }
        return [$out, $stop, $ok && !$stack];
    }

    private function has(array $toks, array $types): bool
    {
        foreach ($toks as $tok) {
            if (in_array($tok[0], $types, true)) {
                return true;
            }
        }
        return false;
    }

    private function text(array $toks): string
    {
        return implode('', array_column($toks, 1));
    }

    private function skipWs(array $toks, int $i): int
    {
        while (isset($toks[$i]) && $toks[$i][0] === 'ws') {
            $i++;
        }
        return $i;
    }

    private function trimWs(array $toks): array
    {
        $toks = array_slice($toks, $this->skipWs($toks, 0));
        while ($toks && end($toks)[0] === 'ws') {
            array_pop($toks);
        }
        return $toks;
    }

    /**
     * The tokens (with matching brackets) that aren't inside brackets.
     */
    private function outer(array $toks): array
    {
        $out = [];
        $depth = 0;
        foreach ($toks as $tok) {
            $type = $tok[0];
            if ($type === ')' || $type === ']') {
                $depth--;
            }
            if ($depth === 0) {
                $out[] = $tok;
            }
            if ($type === '(' || $type === 'fn' || $type === '[') {
                $depth++;
            }
        }
        return $out;
    }

    /**
     * Split tokens (with matching brackets, and no braces) on a token type,
     * where it's not inside brackets.
     */
    private function split(array $toks, string $sep): array
    {
        $parts = [[]];
        $depth = 0;
        foreach ($toks as $tok) {
            $type = $tok[0];
            if ($type === $sep && $depth === 0) {
                $parts[] = [];
                continue;
            }
            if ($type === '(' || $type === 'fn' || $type === '[') {
                $depth++;
            } else if ($type === ')' || $type === ']') {
                $depth--;
            }
            $parts[count($parts) - 1][] = $tok;
        }
        return $parts;
    }

    /**
     * Note the names of the style sheet's @keyframes, so declarations before
     * them can be renamed too.
     */
    private function findKeyframes(array $toks): void
    {
        foreach ($toks as $i => $tok) {
            if ($tok[0] !== 'at' || !preg_match('/^(-[a-z]+-)?keyframes$/', $tok[2])) {
                continue;
            }
            $name = $toks[$this->skipWs($toks, $i + 1)] ?? null;
            if ($name && $name[0] === 'id' && $name[1] === $name[2] &&
                preg_match('/^-?[A-Za-z_][\w\-]*$/', $name[2])
            ) {
                $this->kfnames[$name[2]] = $this->rename ? $name[2] . '-' . $this->cls : $name[2];
            }
        }
    }

    private function rules(array $toks, int $depth): string
    {
        $out = '';
        $pos = 0;
        $n = count($toks);
        while ($pos < $n) {
            $type = $toks[$pos][0];
            if ($type === 'ws' || $type === '}' || $type === ';') {
                $pos++;
            } else if ($type === 'at') {
                $pos++;
                $out .= $this->atRule($toks[$pos - 1][2], $toks, $pos, $depth);
            } else {
                $out .= $this->styleRule($toks, $pos);
            }
        }
        return $out;
    }

    private function atRule(string $name, array $toks, int &$pos, int $depth): string
    {
        list($prelude, $stop, $ok) = $this->collect($toks, $pos, ['{', ';']);
        if ($stop !== '{') {
            return ''; // no block, like @import
        }
        list($block, , $blockok) = $this->collect($toks, $pos, ['}']);
        if (!$ok || $this->has($prelude, self::NOT_IN_PRELUDE)) {
            return '';
        }
        if (in_array($name, self::GROUP_RULES, true)) {
            if ($depth >= self::MAX_DEPTH) {
                return '';
            }
            $inner = $this->rules($block, $depth + 1);
            if ($inner === '') {
                return '';
            }
            return '@' . $name . ' ' . trim($this->text($prelude)) . " {\n" . $inner . "}\n";
        }
        if ($blockok && preg_match('/^(-[a-z]+-)?keyframes$/', $name)) {
            return $this->keyframes($name, $prelude, $block);
        }
        return '';
    }

    private function keyframes(string $atname, array $prelude, array $block): string
    {
        $name = trim($this->text($prelude));
        if (!isset($this->kfnames[$name])) {
            return '';
        }
        $step = '(?:from|to|\d+(?:\.\d+)?%)';
        $out = '';
        $pos = 0;
        $n = count($block);
        while ($pos < $n) {
            list($sel, $stop) = $this->collect($block, $pos, ['{']);
            if ($stop === null) {
                break;
            }
            list($decls, , $ok) = $this->collect($block, $pos, ['}']);
            $sel = trim($this->text($sel));
            if ($ok && !$this->has($decls, self::NOT_IN_BLOCK) &&
                preg_match('/^' . $step . '(?:\s*,\s*' . $step . ')*$/i', $sel)
            ) {
                // z-index and custom properties can be animated
                $out .= $sel . ' {' . $this->declarations($decls) . "}\n";
            }
        }
        return '@' . $atname . ' ' . $this->kfnames[$name] . " {\n" . $out . "}\n";
    }

    private function styleRule(array $toks, int &$pos): string
    {
        list($prelude, $stop, $ok) = $this->collect($toks, $pos, ['{']);
        if ($stop === null) {
            return '';
        }
        list($block, , $blockok) = $this->collect($toks, $pos, ['}']);
        if (!$ok || !$blockok ||
            $this->has($prelude, self::NOT_IN_PRELUDE) ||
            $this->has($block, self::NOT_IN_BLOCK)
        ) {
            return '';
        }
        $sels = [];
        foreach ($this->split($prelude, ',') as $sel) {
            $sel = $this->selector($sel);
            if ($sel !== '') {
                $sels[] = $sel;
            }
        }
        if (!$sels) {
            return '';
        }
        return implode(",\n", $sels) . ' {' . $this->declarations($block) . "}\n";
    }

    /**
     * How many tokens at $i name the page or the question as a whole:
     * html, body, :root, #questionwrapN or the prefix. 0 if they don't.
     */
    private function rootLen(array $sel, int $i): int
    {
        $tok = $sel[$i] ?? null;
        $next = $sel[$i + 1] ?? null;
        if (!$tok) {
            return 0;
        }
        if ($tok[0] === 'id') {
            return in_array(strtolower($tok[2]), ['html', 'body'], true) ? 1 : 0;
        }
        if ($tok[0] === 'd' && preg_match('/^#questionwrap\d+$/', $tok[1])) {
            return 1;
        }
        if ($next && $next[0] === 'id' && (
            ($tok[0] === ':' && strtolower($next[2]) === 'root') ||
            ($tok[0] === 'd' && $tok[1] === '.' && $next[2] === $this->cls)
        )) {
            return 2;
        }
        return 0;
    }

    private function isSiblingCombinator(?array $tok): bool
    {
        return $tok !== null && $tok[0] === 'd' && in_array($tok[1], ['~', '+', '|'], true);
    }

    /**
     * One selector, scoped to the question: under the prefix, or with the
     * prefix in place of a leading html, body, :root or the like. Returns ''
     * for one that can't be kept inside the question.
     */
    private function selector(array $sel): string
    {
        $sel = $this->trimWs($sel);
        if (!$sel) {
            return '';
        }

        // skip what names the page or question: "body", "html > body", ":root"
        $end = 0;
        $i = 0;
        while (($len = $this->rootLen($sel, $i)) > 0) {
            $end = $i + $len;
            $i = $this->skipWs($sel, $end);
            if (isset($sel[$i]) && $sel[$i][0] === 'd' && $sel[$i][1] === '>') {
                $i = $this->skipWs($sel, $i + 1);
            }
        }
        if ($end === 0) {
            // .qscope3 ~ p would be outside the question
            if ($this->isSiblingCombinator($sel[0]) || !$this->bracketsOk($sel, false)) {
                return '';
            }
            return $this->prefix . ' ' . $this->text($sel);
        }

        // the rest applies to the wrapper itself (body.x, :root:hover) until
        // its first combinator, which has to lead into the question
        $rest = array_slice($sel, $end);
        $own = count($rest); // how many of its tokens are about the wrapper
        $depth = 0;
        foreach ($rest as $k => $tok) {
            $type = $tok[0];
            if ($depth === 0) {
                $comb = ($type === 'ws') ? ($rest[$k + 1] ?? null) : $tok;
                if ($this->isSiblingCombinator($comb)) {
                    return '';
                }
                if ($type === 'ws' || ($type === 'd' && $tok[1] === '>')) {
                    $own = $k;
                    break;
                }
            }
            if ($type === '(' || $type === 'fn' || $type === '[') {
                $depth++;
            } else if ($type === ')' || $type === ']') {
                $depth--;
            }
        }
        if (!$this->bracketsOk(array_slice($rest, 0, $own), true) ||
            !$this->bracketsOk(array_slice($rest, $own), false)
        ) {
            return '';
        }
        return $this->prefix . $this->text($rest);
    }

    /**
     * Whether what's in a selector's brackets keeps it inside the question.
     * The prefix only places the element a selector starts from. A selector
     * inside :is(), :where(), :not() or :nth-child(.. of ..) is matched
     * against the whole page: p:is(body.x *) is any p inside a body.x. So
     * those may only say more about the element they're on, with no
     * combinators. :has() looks from the element it's on, so it may have
     * them, other than ones that lead from the wrapper to its siblings.
     *
     * @param bool $onWrapper  Whether the tokens are about the wrapper, not
     *   something inside it
     */
    private function bracketsOk(array $toks, bool $onWrapper): bool
    {
        $n = count($toks);
        for ($i = 0; $i < $n; $i++) {
            $type = $toks[$i][0];
            if ($type === 'fn') {
                $name = $toks[$i][2];
                $args = [];
                $depth = 1;
                while (++$i < $n) {
                    $t = $toks[$i][0];
                    if ($t === '(' || $t === 'fn' || $t === '[') {
                        $depth++;
                    } else if (($t === ')' || $t === ']') && --$depth === 0) {
                        break;
                    }
                    $args[] = $toks[$i];
                }
                if (!$this->functionOk($name, $args, $onWrapper)) {
                    return false;
                }
            } else if ($type === '[') {
                // an attribute selector: names, operators and strings
                while (++$i < $n && $toks[$i][0] !== ']') {
                    if (!in_array($toks[$i][0], ['ws', 'id', 'd', 'str'], true)) {
                        return false;
                    }
                }
            } else if ($type === '(' || $type === ')' || $type === ']') {
                return false;
            }
        }
        return true;
    }

    /**
     * Whether a function in a selector, like :not(), keeps it inside the
     * question, given the tokens between its brackets.
     */
    private function functionOk(string $name, array $args, bool $onWrapper): bool
    {
        if ($name === 'has') {
            // html:has(~ p) would be the wrapper's siblings
            foreach ($onWrapper ? $this->outer($args) : [] as $tok) {
                if ($this->isSiblingCombinator($tok)) {
                    return false;
                }
            }
            return $this->bracketsOk($args, false);
        }
        if (in_array($name, self::NTH_FNS, true)) {
            // a position, like 2n+1; then for some, "of" and selectors
            foreach ($args as $k => $tok) {
                if ($tok[0] === 'id' && strtolower($tok[2]) === 'of') {
                    // which of its siblings match is counted, so on the
                    // wrapper this would tell about its siblings
                    return !$onWrapper && in_array($name, self::NTH_OF_FNS, true) &&
                        $this->compoundsOk(array_slice($args, $k + 1), false);
                }
                $plain = ($tok[0] === 'ws' || $tok[0] === 'id' || ($tok[0] === 'd' &&
                    ($tok[1] === '+' || $tok[1] === '-' || ctype_digit($tok[1][0]))));
                if (!$plain) {
                    return false;
                }
            }
            return true;
        }
        // :is(), :where(), :not(), and any other
        return $this->compoundsOk($args, $onWrapper);
    }

    /**
     * Whether a list of selectors is free of combinators, so each is only
     * about one element, and what's in their brackets is ok too.
     */
    private function compoundsOk(array $toks, bool $onWrapper): bool
    {
        foreach ($this->split($toks, ',') as $sel) {
            foreach ($this->outer($this->trimWs($sel)) as $tok) {
                if ($tok[0] === 'ws' || $this->isSiblingCombinator($tok) ||
                    ($tok[0] === 'd' && $tok[1] === '>')
                ) {
                    return false;
                }
            }
        }
        return $this->bracketsOk($toks, $onWrapper);
    }

    /**
     * A rule's declarations (with matching brackets, and no braces), with
     * the names of this style sheet's keyframes changed to the question's
     * own, and, if limiting, without the ones declarationOk doesn't allow.
     *
     * They're split on ";" outside brackets, as the browser does, so every
     * declaration it sees is one of the pieces.
     */
    private function declarations(array $block): string
    {
        $renaming = $this->rename && $this->kfnames;
        if (!$renaming && !$this->limit) {
            return $this->text($block);
        }
        $out = [];
        foreach ($this->split($block, ';') as $decl) {
            $k = $this->skipWs($decl, 0);
            if (!isset($decl[$k])) {
                continue; // empty
            }
            if ($this->limit && !$this->declarationOk($decl, $k)) {
                continue;
            }
            if ($renaming && $decl[$k][0] === 'id' &&
                preg_match('/^(-[a-z]+-)?animation(-name)?$/i', $decl[$k][2])
            ) {
                for ($m = $k + 1, $n = count($decl); $m < $n; $m++) {
                    if ($decl[$m][0] === 'id' && isset($this->kfnames[$decl[$m][2]])) {
                        $decl[$m][1] = $this->kfnames[$decl[$m][2]];
                    }
                }
            }
            $out[] = $this->text($decl);
        }
        return implode(';', $out);
    }

    /**
     * Whether a declaration, starting at token $k, keeps the question in its
     * place on the page. The same rules as imas_filter_style_attr: no
     * fixed or sticky positioning (an overlay, like a fake login), no
     * z-index above the site's own menus and dialogs, no anchor positioning,
     * and no indirection that could bring those in (custom properties,
     * var(), attr()). Names and values are compared with escapes decoded.
     */
    private function declarationOk(array $decl, int $k): bool
    {
        $colon = $this->skipWs($decl, $k + 1);
        if ($decl[$k][0] !== 'id' || ($decl[$colon][0] ?? '') !== ':') {
            return false; // not a declaration; the browser would ignore it too
        }
        $prop = strtolower($decl[$k][2]);
        if (substr($prop, 0, 2) === '--') {
            return false;
        }
        $prop = preg_replace('/^-[a-z]+-/', '', $prop);

        $val = '';
        foreach (array_slice($decl, $colon + 1) as $tok) {
            if ($tok[0] === 'fn' && in_array($tok[2], ['var', 'attr'], true)) {
                return false;
            }
            $val .= ($tok[0] === 'id') ? strtolower($tok[2]) : $tok[1];
        }
        $val = trim(preg_replace('/!\s*important\s*$/', '', $val));

        if ($prop === 'position') {
            return in_array($val, ['static', 'relative', 'absolute'], true);
        }
        if ($prop === 'z-index') {
            return $val === 'auto' || (preg_match('/^[+-]?\d+$/', $val) && intval($val) <= 10);
        }
        return !preg_match('/^(position-|anchor-|offset)/', $prop);
    }
}
