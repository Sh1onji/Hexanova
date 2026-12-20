<?php
require_once __DIR__ . '/../includes/layout.php';
$user = require_role('customer');

if (is_post()) {
    csrf_check();
    $action = post_str('action', 10);

    if ($action === 'delete') {
        $id = post_int('inquiry_id');
        $stmt = db()->prepare('DELETE FROM inquiry WHERE inquiry_id = :id AND email = :email');
        $stmt->execute([':id' => $id, ':email' => $user['email']]);
        flash_set($stmt->rowCount() ? 'ok' : 'error', $stmt->rowCount()
            ? 'Inquiry deleted.'
            : 'Inquiry not found.');
    }
    redirect('/customer/inquiries.php');
}

$stmt = db()->prepare(
    'SELECT inquiry_id, message, inquiry_date, inquiry_status, response_message
       FROM inquiry WHERE email = :email ORDER BY inquiry_date DESC'
);
$stmt->execute([':email' => $user['email']]);
$inquiries = $stmt->fetchAll();

page_header('My Inquiries', 'customer', true);
?>
<h1>My Inquiries</h1>

<p><a class="btn" href="../inquire.php">Send a new inquiry</a></p>

<section class="card">
    <h2>Past inquiries</h2>
    <?php if (!$inquiries): ?>
        <p class="muted">You have no inquiries yet.</p>
    <?php endif; ?>
    <?php foreach ($inquiries as $i): ?>
        <article class="card">
            <p class="muted small"><?= e($i['inquiry_date']) ?> &middot; <?= e($i['inquiry_status']) ?></p>
            <p><?= nl2br(e($i['message'])) ?></p>
            <?php if ($i['response_message'] !== null && $i['response_message'] !== ''): ?>
                <p><strong>Response:</strong><br><?= nl2br(e($i['response_message'])) ?></p>
            <?php endif; ?>
            <form method="post" class="inline"
                  onsubmit="return confirm('Delete this inquiry? This cannot be undone.');">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="delete">
                <input type="hidden" name="inquiry_id" value="<?= (int) $i['inquiry_id'] ?>">
                <button type="submit" class="btn btn-sm btn-danger">Delete</button>
            </form>
        </article>
    <?php endforeach; ?>
</section>
<?php page_footer();
