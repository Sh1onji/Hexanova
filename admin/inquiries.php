<?php
require_once __DIR__ . '/../includes/layout.php';
$user = require_role('admin');

$statuses = ['Pending', 'Responded', 'Closed'];
$filter = $_GET['status'] ?? '';
if (!in_array($filter, $statuses, true)) { $filter = ''; }

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $id     = (int)($_POST['inquiry_id'] ?? 0);
    $status = (string)($_POST['inquiry_status'] ?? '');
    $reply  = trim((string)($_POST['response_message'] ?? ''));
    if ($id > 0 && in_array($status, $statuses, true) && mb_strlen($reply) <= 2000) {
        $stmt = db()->prepare('UPDATE inquiry SET inquiry_status = :s, response_message = :r WHERE inquiry_id = :id');
        $stmt->execute([':s' => $status, ':r' => ($reply === '' ? null : $reply), ':id' => $id]);
    }
    header('Location: inquiries.php?saved=1' . ($filter !== '' ? '&status=' . urlencode($filter) : ''));
    exit;
}

if ($filter !== '') {
    $stmt = db()->prepare('SELECT * FROM inquiry WHERE inquiry_status = :s ORDER BY inquiry_date DESC LIMIT 200');
    $stmt->execute([':s' => $filter]);
} else {
    $stmt = db()->query('SELECT * FROM inquiry ORDER BY inquiry_date DESC LIMIT 200');
}
$rows = $stmt->fetchAll();
$pending = (int)db()->query("SELECT COUNT(*) FROM inquiry WHERE inquiry_status = 'Pending'")->fetchColumn();

page_header('Inquiries', 'admin');
?>
<h1>Inquiries <small>(<?= $pending ?> pending)</small></h1>

<?php if (isset($_GET['saved'])): ?>
    <p><strong>Saved.</strong></p>
<?php endif; ?>

<p>
    Filter:
    <a href="inquiries.php">All</a>
    <?php foreach ($statuses as $s): ?>
        | <a href="inquiries.php?status=<?= e($s) ?>"><?= e($s) ?></a>
    <?php endforeach; ?>
</p>

<?php if (!$rows): ?>
    <p>No inquiries found.</p>
<?php endif; ?>

<?php foreach ($rows as $r): ?>
    <article style="border:1px solid #888;border-radius:8px;padding:1rem;margin:1rem 0;">
        <p>
            <strong><?= e($r['name']) ?></strong>
            &lt;<a href="mailto:<?= e($r['email']) ?>"><?= e($r['email']) ?></a>&gt;
            &middot; <?= e($r['inquiry_date']) ?>
            &middot; <em><?= e($r['inquiry_status']) ?></em>
        </p>
        <p><?= nl2br(e($r['message'])) ?></p>

        <form method="post" action="inquiries.php<?= $filter !== '' ? '?status=' . e($filter) : '' ?>">
            <?= csrf_field() ?>
            <input type="hidden" name="inquiry_id" value="<?= (int)$r['inquiry_id'] ?>">
            <label>Reply (saved with the inquiry):<br>
                <textarea name="response_message" rows="3" maxlength="2000" style="width:100%;"><?= e((string)$r['response_message']) ?></textarea>
            </label><br>
            <label>Status:
                <select name="inquiry_status">
                    <?php foreach ($statuses as $s): ?>
                        <option value="<?= e($s) ?>"<?= $s === $r['inquiry_status'] ? ' selected' : '' ?>><?= e($s) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <button type="submit">Save</button>
        </form>
    </article>
<?php endforeach; ?>

<?php page_footer(); ?>
