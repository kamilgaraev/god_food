# Боевой MCP Theobroma

Пользователь явно поручил публикацию MCP на PROD в боевом режиме. Сохраняется гостевой сценарий и плашка главной; URL становится https://theobroma.one/mcp. Не переносить DEV-базу, константу/заглушки, noindex или ограничения staging. Разрешение на PROD-публикацию уже дано.

1. Проверить PROD окружение/шлюзы/CDEK/hooks и сделать резервную копию только затрагиваемых файлов/runtime/опций. Готово: production, guestcheckoutyes, yookassa_epl active, customCDEK active, 1С queue толькоpaid/ранееэкспортированным, shipment processing+paid.
2. RED/GREEN матрица enable-gate: PROD только при точном hostname+production-env+отдельном explicit LIVEconstant и adminoption; DEVconstant не включает PROD. Sandbox невозможно включить на PROD даже при ошибочной sandboxoption. Обновить Admin/инструкции/maintenance и добавить отдельный prodbootstrap/timer. Учитывать реальную политику CDEK warehouse-only.
3. Проверить существующие unit/sandbox/guest/protocol тесты и DEV39. Независимый review новой активации и боевой цепочки.
4. Опубликовать только модуль, prodbootstrap, один templatehook, отдельный maintenance; зарегистрировать только MCPbind в runtime с JSON-сравнением до/после и пересоздать только wordpress. Активировать опции наPROD отдельно. DEV остаётся sandbox.
5. Проверить officialSDK безавторизации/публичнуюплашкунаPROD, реальный каталог/ПВЗ/тариф. Создать один контролируемый pending QAзаказ с актуальным товаром под request-only запретом писем/внешних мутаций, проверить нативную страницу ЮKassa до нажатияоплаты, повтор/idempotency/чужойдоступ/срокссылки. Не вызывать process_payment, не создавать реальный платёж и отправление, не ставить paid. Удалить только собственный QAзаказ/ключи/резерв; убедиться,что1Сqueue/платёж/отправка не возникли.
6. Сверить файлы/runtime, главную/каталог/recipe200, noindexтолькоDEV, heartbeat/maintenance. ОбновитьREADME/журналсраздельнымизамерами, Gitcommit/push. Не заявлять проверку реального списания/webhook.

## Результат

Все пункты выполнены. Auth6режимов/stock6/delivery6, прежние69/27/21/52/2иOAuthhelpers прошли. Исправлено найденное review раннее освобождение liveрезерва: nativeURL20мин, обычный Wooрезерв60мин/обычная отмена MCPpending, без вызова финансовогоcancelAPI. Исправлена поддержка OzonIDconstant. DEV39проверок сохраняютsandbox.

PROD: explicit LIVEbootstrap+enabled/guest=true,sandbox=false; merchant SDKme test=false через существующий OAuth.16контролируемых checkoutchecks: реальные СДЭК-ПВЗ/тариф250.99₽, итог1681₽, обычныйyookassa_epl pending,0financial/shipmentHTTP и0mailattempts. Товар без индивидуального stockmanagement не получил reserve-строку, как обычныйWoo.4nativepaybrowser без submit+2expiredURL,7officialSDKNoAuth,65homepagebrowser. Собственные QAзаказ/ключи/корзины удалены.

Сверены14runtimeфайловплагина+шаблон; tests/документациянаPRODнепубликовались. RuntimeJSONизменёнтолькооднимmount, WordPressпересозданодин. Отдельныйprodmaintenance timerуспешен. Главная/рецепты200, каталогпослештатногоредиректа200, noindexтолькоDEV. Backup /opt/theobroma-backups/mcp-prod-20261202-0657/. Реальное списание/paidwebhook не выполнялись.
