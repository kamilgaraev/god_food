# Варианты интерфейса выбора шоколада

Созданы встроенным инструментом imagegen по текущему DEV-интерфейсу и фотографии упаковки из презентации. Концепции, а не утверждённые товарные карточки: реальные названия/изображения ассортимента берутся из каталога при реализации.

1. `01-slots.png` — пять видимых мест (две плитки100г и три батончика30г), отдельная замена через нижнюю панель.
2. `02-compact.png` — готовый состав компактным списком, замена позиции на отдельном экране выбора одного вкуса.
3. `03-steps.png` — пошаговый выбор плиток, затем батончиков, затем проверка состава и добавление в корзину.

Во всех макетах показаны два состояния мобильного интерфейса. Рекомендуемый вариант — первый: вместимость видна сразу, не нужно сначала уменьшать число одного вкуса, чтобы выбрать другой.

## Промпты

Общие требования генерации: high-fidelity Russian mobile UX for THEOBROMA. Reference1 is actual current website interface to redesign; reference2 is actual Theobroma gift packaging photo. Match warm ivory#faf7f1, muted gold#b0903d, charcoal text, elegant serif product title, readable sans-serif controls. Two full mobile states side by side, touch-friendly controls, minimal text, no long descriptions, no scrollbars, no dense long lists. Title «Большой набор», fixed price3100₽, composition exactly2×100г+3×30г, white packages with classical head illustrations. Sticky bottom purchase action. No purple/blue accents, no dashboard or wireframe. Preserve recognizable packaging/branding.

### 1 — По местам в коробке

Left state: short product header/photo and «В вашем наборе». Two larger selected100г tiles in a row, three smaller30г tiles below. Each shows packaging, short flavor and «Заменить»; no quantity steppers. Gold outline highlights one selected slot. Price and «В корзину» at bottom. Right state: same background dimmed with cream bottom sheet titled «Выберите плитку100г», close control and four product cards in2×2grid. One selected with gold check. CTA «Выбрать». This replaces one slot rather than selecting all products from a long list.

### 2 — Готовый состав + замены

Left state: small product photo, title, «Мы подобрали для вас», five compact thumbnail rows. Two grouped as «Плитки ·2шт.», three as «Батончики ·3шт.». Short flavor, weight/quantity and «Заменить». No plus/minus or heavy panels. Ready to buy without customization; sticky price/«В корзину». Right state: fullscreen picker «Заменить плитку100г», «Выберите один вкус», back arrow, spacious two-column grid of four to six product cards and one radio/check selection. Fixed CTA «Сохранить выбор». No long descriptions or counters.

### 3 — Пошаговая сборка

Left state: focused full-screen constructor «Соберите свой набор», progress «Плитки → Батончики → Готово», first step gold. «Выберите2плитки по100г». Four compact product cards in2×2grid with thumbnails, short flavors and quantity controls. Two selected in total. Bottom «Выбрано2из2»,3100₽ and «Далее: батончики». Right state: completed progress, «Ваш набор готов», compact visualization of five selected packages, two summary rows «Плитки100г ·2шт.» and «Батончики30г ·3шт.» each with «Изменить». Price3100₽, quantity «1набор», CTA «Добавить в корзину». Ample space, no long page.

Оригиналы imagegen сохраняются в каталоге generated_images; копии этих трёх концепций также находятся в рабочей папке output/gift-set-concepts-20261221.
