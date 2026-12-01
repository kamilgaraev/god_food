                <article class="cg-gift" data-cg-gift data-cg-description="<?php echo esc_attr($gift['photo_note']); ?>">
                    <a class="cg-gift-image" href="#corporate-request" data-cg-open="<?php echo esc_attr((string) $index); ?>" aria-label="Подробнее о наборе «<?php echo esc_attr($gift['name']); ?>»"><img src="<?php echo esc_url($asset_base . $gift['images'][0]); ?>" alt="Подарочный набор «<?php echo esc_attr($gift['name']); ?>»" width="720" height="430" loading="lazy" decoding="async"></a>
                    <div class="cg-gift-copy">
                        <h3>«<?php echo esc_html($gift['name']); ?>»</h3>
                        <p><?php echo esc_html($gift['description']); ?></p>
                        <?php if ($gift['photo_note'] !== '') : ?><small class="cg-gift-photo-note">Фото — пример оформления</small><?php endif; ?>
                        <dl class="cg-gift-facts">
                            <div><dt>Вес шоколада</dt><dd><?php echo esc_html($gift['weight_label']); ?></dd></div>
                            <div><dt>Минимальный тираж</dt><dd><?php echo $gift['minimum_qty'] !== null ? 'от ' . esc_html((string) $gift['minimum_qty']) . ' шт.' : 'По запросу'; ?></dd></div>
                            <div><dt>Срок изготовления</dt><dd><?php echo $gift['lead_workdays'] !== null ? 'от ' . esc_html((string) $gift['lead_workdays']) . ' рабочих дней' : 'По запросу'; ?></dd></div>
                        </dl>
                        <a class="button" href="#corporate-request" data-cg-open="<?php echo esc_attr((string) $index); ?>">Рассчитать<span class="screen-reader-text"> набор «<?php echo esc_html($gift['name']); ?>»</span></a>
                    </div>
                    <template data-cg-full-facts>
                        <dl class="cg-gift-facts cg-gift-facts--full">
                            <div class="cg-gift-fact-wide"><dt>Состав набора</dt><dd><?php echo esc_html($gift['contents']); ?></dd></div>
                            <div><dt>Вес шоколада</dt><dd><?php echo esc_html($gift['weight_label']); ?></dd></div>
                            <div><dt>Минимальный тираж</dt><dd><?php echo $gift['minimum_qty'] !== null ? 'от ' . esc_html((string) $gift['minimum_qty']) . ' шт.' : 'Уточним при расчёте'; ?></dd></div>
                            <div><dt>Срок изготовления</dt><dd><?php echo $gift['lead_workdays'] !== null ? 'от ' . esc_html((string) $gift['lead_workdays']) . ' рабочих дней' : 'Уточним при расчёте'; ?></dd></div>
                            <?php if ($gift['dimensions'] !== '') : ?><div><dt>Размер упаковки (Д × Ш × В)</dt><dd><?php echo esc_html($gift['dimensions']); ?></dd></div><?php endif; ?>
                            <div class="cg-gift-fact-wide"><dt>Брендирование</dt><dd><?php echo esc_html($gift['branding']); ?></dd></div>
                        </dl>
                    </template>
                    <template data-cg-gallery>
                        <?php foreach ($gift['images'] as $photo_index => $photo) : ?>
                        <button type="button" data-cg-image="<?php echo esc_url($asset_base . $photo); ?>" aria-label="Фото <?php echo esc_attr((string) ($photo_index + 1)); ?> набора «<?php echo esc_attr($gift['name']); ?>»" aria-pressed="<?php echo $photo_index === 0 ? 'true' : 'false'; ?>"><img src="<?php echo esc_url($asset_base . $photo); ?>" alt="" loading="eager"></button>
                        <?php endforeach; ?>
                    </template>
                </article>
