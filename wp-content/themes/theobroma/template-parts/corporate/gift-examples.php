<?php
// Presentation examples are separate from completed client projects.
$args = array('id' => 'cg-gift-examples-title', 'examples' => true, 'portfolio' => array(
            'enabled' => true,
            'title' => 'Подарки с вашим характером',
            'title_accent' => 'характером',
            'intro' => 'Несколько примеров подарков Theobroma. Подберём состав и оформление под вашу компанию, повод и бюджет.',
            'items' => array(
                array('title' => 'Знак внимания', 'text' => 'Шоколад в крафт-конверте с лентой и персональной открыткой.', 'asset' => 'discovery-original.png', 'attachment_id' => 0, 'alt' => 'Набор Theobroma в крафт-конверте'),
                array('title' => 'В фирменных цветах', 'text' => 'Подарочная коробка, любимые вкусы и детали, которые рассказывают о вашем бренде.', 'asset' => 'for-her-original.png', 'attachment_id' => 0, 'alt' => 'Подарочная коробка шоколада Theobroma'),
                array('title' => 'Личное послание', 'text' => 'Открытка с вашим текстом превращает подарок в тёплое обращение к получателю.', 'asset' => 'personalization-original.png', 'attachment_id' => 0, 'alt' => 'Персональная открытка на подарке Theobroma'),
                array('title' => 'Особый повод', 'text' => 'Премиальный набор в коробке с тиснением логотипа. Состав собираем под ваш запрос.', 'asset' => 'premium-original.png', 'attachment_id' => 0, 'alt' => 'Премиальный подарочный набор Theobroma'),
            ),
        ));
include __DIR__ . '/portfolio.php';
