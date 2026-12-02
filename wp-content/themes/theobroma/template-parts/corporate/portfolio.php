<?php
$portfolio = $args['portfolio'] ?? theobroma_corporate_sections()['portfolio'];
$heading_id = $args['id'] ?? 'cg-portfolio-title';
$is_examples = !empty($args['examples']);
$cards = array();
foreach ($portfolio['items'] as $item) {
    $item += array('quantity' => '', 'duration' => '');
    $image = theobroma_corporate_portfolio_image($item);
    if ($image !== '') {
        $cards[] = array('item' => $item, 'image' => $image);
    }
}
if (!$portfolio['enabled'] || $cards === array()) {
    return;
}
?>
<section class="cg-portfolio cg-shell<?php echo $is_examples ? ' cg-gift-examples' : ''; ?>" aria-labelledby="<?php echo esc_attr($heading_id); ?>" data-cg-carousel>
    <header class="cg-section-intro">
        <h2 id="<?php echo esc_attr($heading_id); ?>"><?php echo theobroma_corporate_section_heading($portfolio); ?></h2>
        <?php if ($portfolio['intro'] !== '') : ?><p class="cg-section-description"><?php echo esc_html($portfolio['intro']); ?></p><?php endif; ?>
    </header>
    <div class="cg-portfolio-track" data-cg-track tabindex="0" role="region" aria-label="<?php echo $is_examples ? 'Примеры оформления подарков Theobroma' : 'Корпоративные кейсы Theobroma'; ?>">
        <?php foreach ($cards as $card) : ?>
        <article class="cg-portfolio-card">
            <div class="cg-portfolio-photo"><?php echo $card['image']; ?></div>
            <h3><?php echo esc_html($card['item']['title']); ?></h3>
            <?php if ($card['item']['quantity'] !== '' || $card['item']['duration'] !== '') : ?>
            <dl class="cg-case-facts">
                <?php if ($card['item']['quantity'] !== '') : ?><div><dt>Тираж</dt><dd><?php echo esc_html($card['item']['quantity']); ?></dd></div><?php endif; ?>
                <?php if ($card['item']['duration'] !== '') : ?><div><dt>Срок</dt><dd><?php echo esc_html($card['item']['duration']); ?></dd></div><?php endif; ?>
            </dl>
            <?php endif; ?>
            <?php if ($card['item']['text'] !== '') : ?><p><?php echo esc_html($card['item']['text']); ?></p><?php endif; ?>
        </article>
        <?php endforeach; ?>
    </div>
    <footer class="cg-portfolio-footer">
        <a class="cg-text-link cg-portfolio-cta" href="#corporate-request">Рассчитать на мой тираж</a>
        <?php if (count($cards) > 1) : ?>
        <div class="cg-portfolio-controls"><button type="button" data-cg-direction="-1" aria-label="Предыдущие примеры подарков">‹</button><button type="button" data-cg-direction="1" aria-label="Следующие примеры подарков">›</button></div>
        <?php endif; ?>
    </footer>
</section>
