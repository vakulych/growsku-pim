<div class="page">
    <div class="page-head">
        <h1>Webhooks</h1>
        <form method="post" action="<?= e(base_url('/webhooks/retry')) ?>">
            <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
            <button class="btn">Повторить готовые к отправке</button>
        </form>
    </div>
    <?php if ($notice): ?><div class="alert alert-ok"><?= e($notice) ?></div><?php endif; ?>
    <div class="card">
        <p class="muted">Неуспешные события сохраняются в очереди и повторяются автоматически. Добавьте в cron запуск <code>php scripts/retry_webhooks.php</code> каждую минуту.</p>
        <form method="post" action="<?= e(base_url('/webhooks')) ?>" class="form grid-2">
            <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
            <label>Название<input type="text" name="name"></label>
            <label>URL<input type="url" name="url" placeholder="https://example.com/webhook" required></label>
            <label>События<input type="text" name="events" value="product.updated,price.changed,stock.changed,supplier.synced"></label>
            <label>Secret<input type="text" name="secret" autocomplete="off"></label>
            <label class="check-inline"><input type="checkbox" name="is_active" checked> Активен</label>
            <button class="btn btn-primary">Добавить</button>
        </form>
    </div>
    <div class="card">
        <h2>Список</h2>
        <div class="table-wrap"><table class="mini-table">
            <thead><tr><th>ID</th><th>Название</th><th>URL</th><th>События</th><th></th></tr></thead><tbody>
            <?php foreach ($hooks as $h): ?><tr>
                <td><?= (int)$h['id'] ?></td><td><?= e($h['name']) ?></td><td><?= e($h['url']) ?></td><td><?= e($h['events']) ?></td>
                <td><form method="post" action="<?= e(base_url('/webhooks/' . (int)$h['id'] . '/delete')) ?>"><input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>"><button class="btn btn-sm btn-danger">Удалить</button></form></td>
            </tr><?php endforeach; ?>
            </tbody></table></div>
    </div>
    <div class="card">
        <h2>Последние доставки</h2>
        <div class="table-wrap"><table class="mini-table">
            <thead><tr><th>Дата</th><th>Webhook</th><th>Event</th><th>HTTP</th><th>Статус</th><th>Попытки</th><th>Следующий повтор</th><th>Ответ</th><th>Ошибка</th></tr></thead><tbody>
            <?php foreach ($deliveries as $d): ?><tr>
                <td><?= e($d['created_at']) ?></td><td><?= e($d['name']) ?></td><td><?= e($d['event']) ?></td><td><?= e($d['status_code']) ?></td><td><?= $d['ok']?'yes':'pending / failed' ?></td>
                <td><?= (int)($d['attempts']??0) ?></td><td><?= e($d['next_retry_at']??'—') ?></td><td><?= e($d['response_snippet']??'') ?></td><td><?= e($d['error']) ?></td>
            </tr><?php endforeach; ?>
            </tbody></table></div>
    </div>
</div>
