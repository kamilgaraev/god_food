<?php
declare(strict_types=1);
$root = dirname(__DIR__) . '/wp-content/themes/theobroma/';
$file = $root . 'inc/corporate-gift-catalog.php';
if (!is_file($file)) throw new RuntimeException('Presentation catalog is missing');
require $file;
$gifts = theobroma_corporate_gift_catalog();
if (count($gifts) !== 5) throw new RuntimeException('The presentation defines five gift formats');
$names = [];
foreach ($gifts as $gift) {
    if (isset($names[$gift['name']])) throw new RuntimeException('Duplicate gift');
    $names[$gift['name']] = true;
    if ($gift['minimum_qty'] <= 0 || $gift['lead_workdays'] <= 0) throw new RuntimeException('Missing production terms');
    if ($gift['contents'] === '' || $gift['branding'] === '' || $gift['weight_label'] === '') throw new RuntimeException('Missing product facts');
    foreach ($gift['images'] as $image) {
        if (!is_file($root . 'assets/images/corporate/' . $image)) throw new RuntimeException('Missing gift photo');
    }
    if ($gift['weight_grams'] !== null) {
        foreach ((array) $gift['weight_grams'] as $grams) {
            if (!is_int($grams) || $grams <= 0) throw new RuntimeException('Invalid chocolate weight');
        }
    }
}
$cubes = array_values(array_filter($gifts, static fn(array $gift): bool => str_contains($gift['name'], 'кубиков')));
if (count($cubes) !== 1 || $cubes[0]['weight_grams'] !== 60) throw new RuntimeException('Cube photo labels specify six pieces of 10 g');
echo "Presentation catalog: five formats, production terms, complete facts and photos verified.\n";

$others = theobroma_corporate_other_gifts();
if (count($others) !== 4) throw new RuntimeException('Keep the four photographed ready-made sets');
foreach ($others as $gift) {
    if (!is_file($root . 'assets/images/corporate/' . $gift['images'][0])) throw new RuntimeException('Missing original set photo');
    if ($gift['minimum_qty'] !== null || $gift['lead_workdays'] !== null) throw new RuntimeException('Do not borrow unconfirmed production terms');
}
echo "Other ready-made sets: four original photos retained without assumed production terms.\n";
