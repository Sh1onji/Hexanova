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
    } elseif ($action === 'create') {
        $question = post_str('questions', 2000);
        if (mb_strlen($question) < 10) {
            flash_set('error', 'Your inquiry must be at least 10 characters.');
        } else {
            $stmt = db()->prepare('INSERT INTO inquiry (name, email, message) VALUES (:n, :e, :m)');
            $stmt->execute([':n' => $user['name'], ':e' => $user['email'], ':m' => $question]);
            flash_set('ok', 'Your inquiry was sent.');
        }
    }
    redirect('/customer/inquiries.php');
}

$stmt = db()->prepare(
    'SELECT inquiry_id, message, inquiry_date, inquiry_status, response_message
       FROM inquiry WHERE email = :email ORDER BY inquiry_date DESC'
);
$stmt->execute([':email' => $user['email']]);
$inquiries = $stmt->fetchAll();

page_header('My Inquiries', 'customer');
?>
<h1>My Inquiries</h1>

<section class="card">
    <h2>Send an inquiry</h2>
    <form method="post">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="create">
        <label for="questions">Question</label>
        <textarea id="questions" name="questions" rows="5" maxlength="2000" required></textarea>
        <button type="submit" class="btn">Send Inquiry</button>
    </form>
</section>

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
