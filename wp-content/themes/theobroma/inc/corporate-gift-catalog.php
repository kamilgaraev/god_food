<?php
declare(strict_types=1);

/** Gift formats from the corporate presentation, pages 8–12 (2026-11-11). */
function theobroma_corporate_gift_catalog(): array {
    return array(
        array(
            'name' => 'Конверт с двумя батончиками',
            'images' => array('discovery-original.png'),
            'description' => 'Два батончика по 30 г — молочный и горький — в подарочном конверте.',
            'contents' => 'Два батончика по 30 г — молочный и горький.',
            'weight_grams' => 60,
            'weight_label' => '60 г',
            'minimum_qty' => 300,
            'lead_workdays' => 10,
            'dimensions' => '20 × 15 × 3 см',
            'branding' => 'Конверт или пакет с вашим дизайном, наклейка с логотипом. Принимаем ваш макет или разрабатываем его сами.',
            'photo_note' => 'На фото — пример оформления. В предложение входят два батончика по 30 г.',
            'source_page' => 8,
        ),
        array(
            'name' => 'Набор из шести кубиков',
            'images' => array('catalog-six-cubes.jpeg', 'catalog-single-cube.jpeg', 'catalog-cube-chocolate.jpeg'),
            'description' => 'Шесть вкусов шоколада — по одному кусочку каждого, в отдельных кубиках размером 4 см.',
            'contents' => 'Шесть вкусов шоколада, по одному кусочку каждого. Каждый кусочек упакован в кубик 4 см.',
            'weight_grams' => 60,
            'weight_label' => '60 г (6 × 10 г)',
            'minimum_qty' => 300,
            'lead_workdays' => 10,
            'dimensions' => '20 × 12 × 4,5 см',
            'branding' => 'Коробка с крышкой или шубером. Возможно брендирование упаковки.',
            'photo_note' => '',
            'source_page' => 9,
        ),
        array(
            'name' => 'Коробка с шубером',
            'images' => array('catalog-sleeve-box.jpeg'),
            'description' => 'Шоколад 100 г и два батончика по 30 г или два шоколада по 100 г.',
            'contents' => 'На выбор: шоколад 100 г и два батончика по 30 г либо два шоколада по 100 г.',
            'weight_grams' => array(160, 200),
            'weight_label' => '160 или 200 г',
            'minimum_qty' => 100,
            'lead_workdays' => 14,
            'dimensions' => '20 × 18 × 4,5 см',
            'branding' => 'Ваше оформление на шубере. Можем подготовить дизайн и мокап.',
            'photo_note' => '',
            'source_page' => 10,
        ),
        array(
            'name' => 'Коробка с крышкой',
            'images' => array('for-her-original.png'),
            'description' => 'Три шоколада по 100 г в подарочной коробке с крышкой.',
            'contents' => 'Три шоколада по 100 г.',
            'weight_grams' => 300,
            'weight_label' => '300 г',
            'minimum_qty' => 100,
            'lead_workdays' => 14,
            'dimensions' => '30 × 18 × 4,5 см',
            'branding' => 'Ваше оформление на коробке. Можем подготовить дизайн и мокап.',
            'photo_note' => '',
            'source_page' => 11,
        ),
        array(
            'name' => 'Коробка с ложементом',
            'images' => array('catalog-insert-box.jpeg'),
            'description' => 'Два шоколада по 100 г, три по 30 г, мраморная дощечка и золотая вилочка для шоколада.',
            'contents' => 'Два вида шоколада по 100 г, три вида по 30 г, мраморная дощечка и золотая вилочка для шоколада.',
            'weight_grams' => 290,
            'weight_label' => '290 г',
            'minimum_qty' => 10,
            'lead_workdays' => 14,
            'dimensions' => '30 × 18 × 4,5 см',
            'branding' => 'Брендирование большой коробки с ложементом. Можем подготовить дизайн и мокап.',
            'photo_note' => '',
            'source_page' => 12,
        ),
    );
}

/** Additional sets from the customer's real photos; terms are not assumed. */
function theobroma_corporate_other_gifts(): array {
    $items = array(
        array('Три батончика', 'gift-three-bars.jpeg', 'Три батончика по 30 г в подарочной коробке.', 90),
        array('Пять батончиков', 'gift-five-bars.jpeg', 'Пять батончиков по 30 г в подарочной коробке.', 150),
        array('Шоколад и два батончика', 'gift-chocolate-two-bars.jpeg', 'Шоколад 100 г и два батончика по 30 г.', 160),
        array('Большой шоколадный набор', 'gift-large-chocolate.jpeg', 'Два шоколада по 100 г и три батончика по 30 г.', 290),
    );
    return array_map(static fn(array $item): array => array(
        'name' => $item[0],
        'images' => array($item[1]),
        'description' => $item[2],
        'contents' => $item[2],
        'weight_grams' => $item[3],
        'weight_label' => $item[3] . ' г',
        'minimum_qty' => null,
        'lead_workdays' => null,
        'dimensions' => '',
        'branding' => 'Возможности брендирования, тираж и сроки уточним при расчёте.',
        'photo_note' => '',
    ), $items);
}
