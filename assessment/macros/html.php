<?php

// html markup macros

array_push(
    $GLOBALS['allowedmacros'],
    'formhoverover',
    'formpopup',
    'forminlinebutton'
);

function formhoverover($label, $tip) {
    if (function_exists('filter')) {
        $tip = filter($tip);
    }
    // tip may contain HTML (instructor-authored), so pass it directly to tipshow
    // via inline handlers rather than data-tip, which is shown as plain text
    $tip = Sanitize::encodeStringForJavascript($tip);
    $tip = str_replace('`', '&#96;', $tip);
    return '<span role="button" tabindex="0" class="link" onmouseover="tipshow(this,\'' . $tip . '\')" onfocus="tipshow(this,\'' . $tip . '\')" onmouseout="tipout()" onblur="tipout()">' . $label . '</span>';
}

function formpopup($label, $content, $width = 600, $height = 400, $type = 'link', $scroll = 'null', $id = 'popup', $ref = '', $presanitized = false) {
    global $urlmode;
    if (!$presanitized) {
        $labelSanitized = Sanitize::encodeStringForDisplay($label);
    } else {
        $labelSanitized = $label;
    }
    if (!is_scalar($content)) {
        echo "invalid content in formpopup";
        return '';
    }
    if (!is_scalar($label)) {
        echo "invalid label in formpopup";
        return '';
    }
    if (is_array($width)) {
        echo "width should not be array in formpopup";
        $width = 600;
    }

    // click tracking; handled by the delegated [data-popup] handler in general.js
    $recattrs = '';
    if ($ref != '') {
        if (strpos($ref, '-') !== false) {
            $ref = explode('-', $ref);
            $contentadd = 'Q' . $ref[1] . ': ';
            $ref = $ref[0];
        } else {
            $contentadd = '';
        }
        if (strpos($content, 'watchvid.php') !== false) {
            $cp = explode('?url=', $content);
            $recinfo = $contentadd . trim(urldecode($cp[1] ?? ''));
        } else {
            $recinfo = $contentadd . trim($content);
        }
        $recattrs = ' data-popuprec="extref-' . Sanitize::encodeStringForDisplay($ref) . '"'
            . ' data-popuprecinfo="' . Sanitize::encodeStringForDisplay($recinfo, true) . '"';
    }

    $isimg = (strpos($label, '<img') !== false);
    if (!$isimg && $type == 'button' && substr($content, 0, 31) == 'http://www.youtube.com/watch?v=') {
        $content = $GLOBALS['basesiteurl'] . "/assessment/watchvid.php?url=" . Sanitize::encodeUrlParam($content);
        $width = 660;
        $height = 525;
    }

    $features = 'width=' . intval($width) . ',height=' . ($height === 'fit' ? 'fit' : intval($height));
    if (in_array(strtolower((string)$scroll), ['1', 'true'])) {
        $features .= ',scrollbars=1';
    }
    $attrs = ' data-popup="' . $features . '"'
        . ' data-popupname="' . Sanitize::encodeStringForDisplay($id) . '"' . $recattrs;

    // URLs open directly; anything else is HTML shown in a sandboxed (no script) frame
    $isurl = (preg_match('/^https?:\/\//i', $content) === 1);
    $contentattr = ($isurl ? ' data-href="' : ' data-popuphtml="') . Sanitize::encodeStringForDisplay($content, true) . '"';

    if ($isimg) {
        return '<button type="button" class="nopad plain"' . $contentattr . $attrs . '>' . $label . '</button>';
    } else if ($type == 'link') {
        if ($isurl) {
            // prepped keeps initlinkmarkup from turning video links into embeds
            return '<a href="' . Sanitize::encodeStringForDisplay($content, true) . '" target="_blank" class="prepped"' . $attrs . '>' . $labelSanitized . '</a>';
        } else {
            return '<a href="#"' . $contentattr . $attrs . '>' . $labelSanitized . '</a>';
        }
    } else if ($type == 'button') {
        return '<button type="button"' . $contentattr . $attrs . '>' . $labelSanitized . '</button>';
    }
    return '';
}

function forminlinebutton($label, $content, $style = 'button', $outstyle = 'block') {
    if (!is_scalar($content)) {
        echo "invalid content in forminlinebutton";
        return '';
    }
    if (!is_scalar($style)) {
        echo "invalid style in forminlinebutton";
        return '';
    }
    if (!is_scalar($label)) {
        echo "invalid label in forminlinebutton";
        return '';
    }

    $r = uniqid();
    $label = str_replace('"', '', $label);
    $common = 'id="inlinebtn' . $r . '" aria-controls="inlinebtnc' . $r . '" aria-expanded="false" onClick="toggleinlinebtn(\'inlinebtnc' . $r . '\', \'inlinebtn' . $r . '\');return false;"';
    if ($style == 'link') {
        $out = '<a href="#" ' . $common . '>' . $label . '</a>';
    } else {
        $out = '<button type="button" ' . $common . '>' . $label . '</button>';
    }
    if ($outstyle == 'inline') {
        $out .= ' <span id="inlinebtnc' . $r . '" style="display:none;" aria-hidden="true">' . $content . '</span>';
    } else {
        $out .= '<div id="inlinebtnc' . $r . '" style="display:none;" aria-hidden="true">' . $content . '</div>';
    }
    return $out;
}
