<?php
// php tests/pricing.test.php
define('ABSPATH', __DIR__);
require __DIR__ . '/../bt-dtf/includes/pricing.php';

$fails = 0;
function ok($label, $got, $want, $tol = 0.01) {
    global $fails;
    $pass = abs($got - $want) <= $tol;
    if (!$pass) $fails++;
    echo ($pass ? 'ok   ' : 'FAIL ') . $label . ($pass ? '' : " got $got want $want") . "\n";
}

$s = ['canvas_width' => 22, 'moq_sq_in' => 264, 'pricing_mode' => 'flat',
      'pricing_tiers' => [['max'=>264,'rate'=>0.056], ['max'=>1320,'rate'=>0.037], ['max'=>9999,'rate'=>0.020]]];
$layout = ['w'=>22, 'h'=>120.0, 'p'=>[['x'=>0,'y'=>0,'w'=>10,'h'=>119.8]]];
$man    = [['w'=>'10.00','h'=>'12.00','qty'=>20]];

ok('honest order bills the sheet',      btdtf_billable_sq_in(2640, $layout, $man, null, $s), 2640);
ok('browser rounding is ignored',       btdtf_billable_sq_in(528, ['h'=>24.0136], null, null, $s), 528.2992);
ok('understated area: layout wins',     btdtf_billable_sq_in(264, $layout, null, null, $s), 2640);
ok('understated h: placements win',     btdtf_billable_sq_in(264, ['h'=>1,'p'=>[['y'=>100,'h'=>20]]], null, null, $s), 2640);
ok('understated area: image wins',      btdtf_billable_sq_in(264, null, null, [6600, 36000], $s), 2640, 1);
ok('image alone stays within rounding',  btdtf_billable_sq_in(528, null, null, [6600, 7200], $s), 528, 0.2);
ok('understated area: design list wins',btdtf_billable_sq_in(264, null, $man, null, $s), 2398, 2);
ok('larger posted area is kept',        btdtf_billable_sq_in(3000, $layout, null, null, $s), 3000);
ok('minimum order applies',             btdtf_billable_sq_in(10, null, null, null, $s), 264);
ok('nothing to bill',                   btdtf_billable_sq_in(0, null, null, null, $s), 0);

ok('flat price',                        btdtf_calc_price(2640, $s), 52.80);
ok('flat floor',                        btdtf_calc_price(265, $s), 264 * 0.056);
$g = ['pricing_mode'=>'graduated'] + $s;
ok('graduated past last tier',          btdtf_calc_price(11000, $g), 264*0.056 + 1056*0.037 + 9680*0.020);
$f = ['pricing_mode'=>'fixed','sheet_prices'=>[['len'=>12,'price'=>10],['len'=>24,'price'=>18]]] + $s;
ok('fixed sheet',                       btdtf_calc_price(528, $f), 18);
ok('fixed past largest',                btdtf_calc_price(22*36, $f), 27);

exit($fails ? 1 : 0);
