<?php
if (!defined('ABSPATH')) exit;

/**
 * Square inches to bill. $posted is what the browser says; the other arguments
 * are evidence of what will actually be printed, and the largest one wins.
 *
 * $layout   cleaned layout array (w, h, p[x,y,w,h]) or null
 * $manifest decoded design list (w, h, qty) or null
 * $png      getimagesize() of the combined sheet, or null
 */
function btdtf_billable_sq_in($posted, $layout, $manifest, $png, $settings) {
    $w   = floatval($settings['canvas_width'] ?? 22) ?: 22;
    $moq = floatval($settings['moq_sq_in'] ?? 0) ?: 264; // same fallback as the builder

    $len = 0;
    if (is_array($layout)) {
        $len = floatval($layout['h'] ?? 0);
        foreach ((array) ($layout['p'] ?? []) as $p) {
            $len = max($len, floatval($p['y'] ?? 0) + floatval($p['h'] ?? 0));
        }
    }
    // The sheet image is the full sheet width, so its shape gives its length
    // whatever its resolution. The 1px margins absorb canvas rounding.
    if (!empty($png[0]) && !empty($png[1])) {
        $len = max($len, ($png[1] - 1) / ($png[0] + 1) * $w);
    }

    // Pieces cannot overlap, so the sheet is at least their total area.
    // Sizes are sent to 2 decimals, hence the .005 allowance.
    $pieces = 0;
    foreach ((array) $manifest as $d) {
        if (!is_array($d)) continue;
        $dw = max(0, floatval($d['w'] ?? 0) - 0.005);
        $dh = max(0, floatval($d['h'] ?? 0) - 0.005);
        $pieces += $dw * $dh * max(1, intval($d['qty'] ?? 1));
    }

    $seen = max($len * $w, $pieces);
    // The browser rounds its area to a whole number; bill the exact figure when
    // the two agree, so the cart matches the price the builder showed.
    $sq = ($seen > 0 && $posted <= $seen + 1) ? $seen : max($posted, $seen);

    return $sq > 0 ? max($sq, $moq) : 0;
}

/**
 * Server-side price for sq_in square inches, mirroring calcPrice() in the
 * builder (includes/frontend.php) and the identical price() preview in this
 * file. The add-to-cart AJAX handler used to take the customer's own POSTed
 * price at face value — anyone could submit an arbitrary low price alongside
 * a legitimate sq_inches and check out a sheet for pennies. This recomputes
 * the price from the stored tiers/sheet settings so the POSTed price is
 * never trusted.
 */
function btdtf_calc_price($sq_in, $settings) {
    $mode   = $settings['pricing_mode']  ?? 'flat';
    $tiers  = $settings['pricing_tiers'] ?? [];
    $sheets = $settings['sheet_prices']  ?? [];
    $w      = floatval($settings['canvas_width'] ?? 22) ?: 22;

    if ($mode === 'fixed' && $sheets) {
        $len = $sq_in / $w;
        foreach ($sheets as $sh) {
            if ($len <= $sh['len'] + 0.001) return (float) $sh['price'];
        }
        $b = end($sheets);
        return (float) $b['price'] + ($len - $b['len']) * ($b['price'] / $b['len']);
    }
    if (!$tiers) return $sq_in * 0.02;

    if ($mode === 'graduated') {
        $total = 0; $prev = 0;
        $last = count($tiers) - 1;
        foreach (array_values($tiers) as $i => $t) {
            $max  = $i === $last ? INF : $t['max']; // as the builder: top rate is open-ended
            $part = min($sq_in, $max) - $prev;
            if ($part > 0) $total += $part * $t['rate'];
            if ($sq_in <= $max) break;
            $prev = $max;
        }
        return $total;
    }

    // Flat / whole sheet: never less than a full sheet at the top of a lower tier.
    $price = null; $floor = 0;
    foreach ($tiers as $t) {
        if ($sq_in <= $t['max']) { $price = $sq_in * $t['rate']; break; }
        $floor = max($floor, $t['max'] * $t['rate']);
    }
    if ($price === null) { $last = end($tiers); $price = $sq_in * $last['rate']; }
    return max($price, $floor);
}
