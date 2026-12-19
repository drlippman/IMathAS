<?php

namespace IMathAS\assess2\questions\answerboxes;

use Sanitize;

/**
 * Helper for preparing choice HTML when choices contain interactive graphs
 * (e.g. showplot/showasciisvg <embed> elements) or complex block content
 * (e.g. coordinate tables in graphdisp==0 mode).
 *
 * Keeps interactive/complex elements outside <label> and assigns matching
 * neutral identifiers to both the <label> and embedded graphs while guarding
 * against double-labeling when an author already prefixed choices.
 */
class ChoiceLabelHelper
{
    /**
     * Check whether choice HTML contains an interactive graph or complex block
     * content that should not be placed inside a <label>.
     */
    public static function hasInteractiveOrComplexContent(string $html): bool
    {
        if (preg_match('/<embed\b(?![^>]*\bdata-noexplore\b)/i', $html)) {
            return true;
        }
        if (stripos($html, '<table') !== false) {
            return true;
        }
        if (strpos($html, 'Graphing window shows horizontal axis') !== false) {
            return true;
        }
        return false;
    }

    /**
     * Check whether plain text already starts with a choice/option/graph prefix
     * (e.g. "A.", "(a)", "b)", "1.", "Graph A", "Option 1", "Choice 2").
     */
    public static function hasExplicitPrefix(string $plainText): bool
    {
        $t = trim(preg_replace('/[\s\x{00A0}]+/u', ' ', $plainText));
        if ($t === '') {
            return false;
        }
        return (bool) preg_match(
            '/^(?:\([A-Za-z0-9]{1,3}\)|[A-Za-z0-9]{1,2}[.):]|(?:i|ii|iii|iv|v|vi|vii|viii|ix|x)[.)])(?:\s|$)|^(?:option|choice|graph|figure|fig\.?|plot|part|item)\s+[A-Za-z0-9]+\b/i',
            $t
        );
    }

    /**
     * Prepare all choices in display order.
     *
     * @param array  $orderedChoices HTML strings in display order (0..n-1)
     * @param string $prefixStyle    'alpha' (A., B., C., ...) or 'numeric' (1., 2., 3., ...)
     * @param string $srWord         Screen-reader prefix word (defaults to _('Choice'))
     * @return array Each element has:
     *   - 'separated' (bool): true if mediaHtml must be placed outside <label>
     *   - 'hasInteractiveGraph' (bool): true if choice contains an interactive SVG <embed>
     *   - 'labelHtml' (string): HTML for inside <label for="...">
     *   - 'mediaHtml' (string): HTML for outside <label> inside .choice-media
     */
    public static function prepareChoices(
        array $orderedChoices,
        string $prefixStyle = 'alpha',
        string $srWord = ''
    ): array {
        if ($srWord === '') {
            $srWord = _('Choice');
        }

        $graphdisp = $_SESSION['graphdisp'] ?? 1;
        $svgInteractive = ($graphdisp == 1 || $graphdisp == 3);

        $anyComplex = false;
        $meta = [];
        $interactiveLeads = [];

        foreach ($orderedChoices as $i => $raw) {
            $html = (string) $raw;
            $pos = self::findComplexStart($html);
            $isComplex = ($pos !== false);
            $hasEmbed = (bool) preg_match('/<embed\b(?![^>]*\bdata-noexplore\b)/i', $html);
            $hasInteractiveGraph = ($svgInteractive && $hasEmbed);
            $isGraph = ($hasEmbed || strpos($html, 'Graphing window shows horizontal axis') !== false);
            if ($isComplex) {
                $anyComplex = true;
                $before = substr($html, 0, $pos);
                $after = substr($html, $pos);
                $leadText = self::extractPlainText($before);
                $interactiveLeads[] = function_exists('mb_strtolower')
                    ? mb_strtolower($leadText, 'UTF-8')
                    : strtolower($leadText);
            } else {
                $before = $html;
                $after = '';
                $leadText = self::extractPlainText($html);
            }
            $meta[$i] = [
                'html' => $html,
                'isComplex' => $isComplex,
                'hasInteractiveGraph' => $hasInteractiveGraph,
                'isGraph' => $isGraph,
                'before' => $before,
                'after' => $after,
                'leadText' => $leadText,
            ];
        }

        // Fast path: no interactive graphs or tables in any choice
        if (!$anyComplex) {
            $out = [];
            foreach ($meta as $i => $m) {
                $out[$i] = [
                    'separated' => false,
                    'hasInteractiveGraph' => false,
                    'labelHtml' => $m['html'],
                    'mediaHtml' => '',
                ];
            }
            return $out;
        }

        // Add visual prefixes if any interactive choice has no leading text
        // or if two interactive choices share the same leading text.
        $addVisualPrefixes = false;
        $seenLeads = [];
        foreach ($interactiveLeads as $lead) {
            if ($lead === '' || isset($seenLeads[$lead])) {
                $addVisualPrefixes = true;
                break;
            }
            $seenLeads[$lead] = true;
        }

        $srWordSafe = Sanitize::encodeStringForDisplay($srWord);
        $out = [];

        foreach ($meta as $i => $m) {
            $token = self::indexToken($i, $prefixStyle);
            $defaultPlainLabel = $srWord . ' ' . $token;
            $visualPrefixHtml = '<span class="choice-prefix"><span class="sr-only">' .
                $srWordSafe . '&nbsp;' . $token . '.</span></span>';
            $alreadyPrefixed = self::hasExplicitPrefix($m['leadText']);

            if (!$m['isComplex']) {
                $labelHtml = ($addVisualPrefixes && !$alreadyPrefixed)
                    ? $visualPrefixHtml . ' ' . $m['html']
                    : $m['html'];
                $out[$i] = [
                    'separated' => false,
                    'hasInteractiveGraph' => false,
                    'labelHtml' => $labelHtml,
                    'mediaHtml' => '',
                ];
                continue;
            }

            $srMediaHint = '';
            if ($m['hasInteractiveGraph']) {
                $srMediaHint = _('interactive graph');
            } else if ($m['isGraph']) {
                $srMediaHint = _('graph');
            } else {
                $srMediaHint = _('table');
            }

            $canSplitBefore = ($m['leadText'] !== '' && self::hasBalancedTags($m['before']));

            if ($canSplitBefore) {
                // Move any trailing <br> from before-text to after-text so <label> stays inline
                $beforeHtml = $m['before'];
                $afterHtml = $m['after'];
                if (preg_match('/((?:\s|<br\s*\/?>)+)$/i', $beforeHtml, $brMatch)) {
                    $trailing = $brMatch[1];
                    $beforeHtml = substr($beforeHtml, 0, -strlen($trailing));
                    if (stripos($trailing, '<br') !== false) {
                        $afterHtml = ltrim($trailing) . $afterHtml;
                    }
                }
                $beforeHtml = trim($beforeHtml);

                if ($addVisualPrefixes && !$alreadyPrefixed) {
                    $labelHtml = $visualPrefixHtml . ' ' . $beforeHtml;
                    $cleanLead = self::cleanGraphLabel($m['leadText']);
                    $graphLabel = $cleanLead !== ''
                        ? $defaultPlainLabel . ', ' . $cleanLead
                        : $defaultPlainLabel;
                } else {
                    $labelHtml = $beforeHtml;
                    $graphLabel = self::formatGraphLabel(self::cleanGraphLabel($m['leadText']), $srWord);
                }
                if ($srMediaHint !== '' && stripos($m['leadText'], $srMediaHint) === false) {
                    $labelHtml .= '<span class="sr-only">, ' . Sanitize::encodeStringForDisplay($srMediaHint) . '</span>';
                }
                $mediaHtml = self::injectGraphLabels($afterHtml, $graphLabel);
            } else {
                // Keep entire choice HTML intact inside .choice-media so tags aren't broken
                if ($m['leadText'] !== '' && ($alreadyPrefixed || !$addVisualPrefixes)) {
                    // Author's label is already visible inside $m['html']; keep <label> sr-only
                    $graphLabel = self::formatGraphLabel(self::cleanGraphLabel($m['leadText']), $srWord);
                    $srText = ($srMediaHint !== '' && stripos($graphLabel, $srMediaHint) === false)
                        ? $graphLabel . ', ' . $srMediaHint
                        : $graphLabel;
                    $labelHtml = '<span class="sr-only">' . Sanitize::encodeStringForDisplay($srText) . '</span>';
                } else {
                    $labelHtml = $visualPrefixHtml;
                    if ($srMediaHint !== '') {
                        $labelHtml .= '<span class="sr-only">, ' . Sanitize::encodeStringForDisplay($srMediaHint) . '</span>';
                    }
                    $graphLabel = $defaultPlainLabel;
                }
                $mediaHtml = self::injectGraphLabels($m['html'], $graphLabel);
            }

            $out[$i] = [
                'separated' => true,
                'hasInteractiveGraph' => $m['hasInteractiveGraph'],
                'labelHtml' => $labelHtml,
                'mediaHtml' => $mediaHtml,
            ];
        }

        return $out;
    }

    /**
     * Return true if any prepared choice contains an interactive SVG graph.
     */
    public static function hasInteractiveGraphs(array $preparedChoices): bool
    {
        foreach ($preparedChoices as $item) {
            if (!empty($item['hasInteractiveGraph'])) {
                return true;
            }
        }
        return false;
    }

    /**
     * Return true if any prepared choice has non-interactive content placed
     * outside its <label> (e.g. tables or text-mode graph descriptions).
     */
    public static function hasSeparatedNonInteractiveContent(array $preparedChoices): bool
    {
        foreach ($preparedChoices as $item) {
            if (!empty($item['separated']) && empty($item['hasInteractiveGraph'])) {
                return true;
            }
        }
        return false;
    }

    /**
     * Add data-graph-label="..." to interactive <embed> tags in $html that don't
     * already have data-noexplore or data-graph-label.
     */
    public static function injectGraphLabels(string $html, string $graphLabel): string
    {
        $pattern = '/<embed\b(?![^>]*\bdata-noexplore\b)(?![^>]*\bdata-graph-label\b)([^>]*?)(\/?)>/i';
        $count = preg_match_all($pattern, $html);
        if (!$count) {
            return $html;
        }
        $idx = 0;
        return preg_replace_callback(
            $pattern,
            function ($m) use ($graphLabel, $count, &$idx) {
                $idx++;
                $lbl = ($count > 1) ? sprintf(_('%s, graph %d'), $graphLabel, $idx) : $graphLabel;
                $attrs = rtrim($m[1]);
                $close = ($m[2] === '/') ? ' />' : '>';
                return '<embed' . $attrs . ' data-graph-label="' . Sanitize::encodeStringForDisplay($lbl) . '"' . $close;
            },
            $html
        );
    }

    /**
     * Find byte offset of the first interactive graph / complex element, or false.
     */
    private static function findComplexStart(string $html)
    {
        $best = false;
        if (preg_match('/<embed\b(?![^>]*\bdata-noexplore\b)/i', $html, $m, PREG_OFFSET_CAPTURE)) {
            $best = $m[0][1];
        }
        if (preg_match('/<table\b/i', $html, $m, PREG_OFFSET_CAPTURE)) {
            if ($best === false || $m[0][1] < $best) {
                $best = $m[0][1];
            }
        }
        $gwPos = strpos($html, 'Graphing window shows horizontal axis');
        if ($gwPos !== false && ($best === false || $gwPos < $best)) {
            $best = $gwPos;
        }
        return $best;
    }

    private static function extractPlainText(string $html): string
    {
        $text = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        return trim(preg_replace('/[\s\x{00A0}]+/u', ' ', $text));
    }

    private static function cleanGraphLabel(string $text): string
    {
        $text = trim($text);
        $text = rtrim($text, ".: \t\n\r\0\x0B");
        return trim($text);
    }

    private static function formatGraphLabel(string $cleanText, string $srWord): string
    {
        if ($cleanText === '') {
            return $srWord;
        }
        // Expand bare single-token labels like "A", "(a)", "1)" to "Choice A" / "Choice 1"
        if (preg_match('/^\(?([A-Za-z0-9]{1,2})\)?$/', $cleanText, $m)) {
            return $srWord . ' ' . $m[1];
        }
        return $cleanText;
    }

    private static function indexToken(int $i, string $style): string
    {
        if ($style === 'numeric') {
            return (string) ($i + 1);
        }
        $tok = '';
        $n = $i;
        do {
            $tok = chr(65 + ($n % 26)) . $tok;
            $n = intdiv($n, 26) - 1;
        } while ($n >= 0);
        return $tok;
    }

    private static function hasBalancedTags(string $html): bool
    {
        if (strpos($html, '<') === false) {
            return true;
        }
        // Ignore `<` inside backtick-delimited ASCIImath expressions
        $cleaned = preg_replace('/`[^`]*`/', '', $html);
        if (strpos($cleaned, '<') === false) {
            return true;
        }
        $void = [
            'area', 'base', 'br', 'col', 'embed', 'hr', 'img', 'input',
            'link', 'meta', 'param', 'source', 'track', 'wbr',
        ];
        $stack = [];
        if (preg_match_all('/<(\/?)([a-z][a-z0-9]*)\b[^>]*?(\/?)>/i', $cleaned, $matches, PREG_SET_ORDER)) {
            foreach ($matches as $m) {
                $isClose = ($m[1] === '/');
                $tag = strtolower($m[2]);
                $isSelf = ($m[3] === '/');
                if ($isSelf || in_array($tag, $void, true)) {
                    continue;
                }
                if (!$isClose) {
                    $stack[] = $tag;
                } else {
                    if (empty($stack) || end($stack) !== $tag) {
                        return false;
                    }
                    array_pop($stack);
                }
            }
        }
        return empty($stack);
    }
}
