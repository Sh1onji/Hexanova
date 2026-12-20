<?php
require_once __DIR__ . '/../includes/layout.php';
require_once __DIR__ . '/../includes/catalog.php';
require_role('admin');

if (is_post()) {
    csrf_check();
    $id = post_int('inquiry_id');
    $status = post_str('inquiry_status', 20);
    $response = post_str('response_message', 2000);
    $statuses = ['Pending', 'Responded', 'Closed'];

    if ($id < 1 || !in_array($status, $statuses, true)) {
        flash_set('error', 'Invalid inquiry update.');
    } else {
        try {
            $stmt = db()->prepare(
                'UPDATE inquiry SET inquiry_status = :status, response_message = :response WHERE inquiry_id = :id'
            );
            $stmt->execute([
                ':status' => $status,
                ':response' => $response === '' ? null : $response,
                ':id' => $id,
            ]);
            flash_set('ok', 'Inquiry updated.');
        } catch (PDOException $ex) {
            error_log($ex->getMessage());
            flash_set('error', 'Could not update the inquiry. Please try again.');
        }
    }
    redirect('/admin/inquiries.php');
}

$rows = db()->query(
    'SELECT inquiry_id, name, email, message, inquiry_date, inquiry_status, response_message
       FROM inquiry ORDER BY inquiry_date DESC'
)->fetchAll();

page_header('Inquiries', 'admin');
?>
<h1>Inquiries</h1>
<p class="muted small">Customer questions submitted through the inquiry form.</p>

<div class="table-wrap"><table>
    <thead><tr>
        <th>Date</th><th>Name</th><th>Email</th><th>Question</th><th>Status / response</th>
    </tr></thead>
    <tbody>
    <?php if (!$rows): ?>
        <tr><td colspan="5" class="muted">No inquiries have been submitted.</td></tr>
    <?php endif; ?>
    <?php foreach ($rows as $row): ?>
        <tr>
            <td><?= e(pretty_date($row['inquiry_date'])) ?></td>
            <td><?= e($row['name']) ?></td>
            <td><?= e($row['email']) ?></td>
            <td><?= e($row['message']) ?></td>
            <td>
                <form method="post">
                    <?= csrf_field() ?>
                    <input type="hidden" name="inquiry_id" value="<?= (int) $row['inquiry_id'] ?>">
                    <label for="status-<?= (int) $row['inquiry_id'] ?>">Status</label>
                    <select id="status-<?= (int) $row['inquiry_id'] ?>" name="inquiry_status">
                        <?php foreach (['Pending', 'Responded', 'Closed'] as $status): ?>
                            <option value="<?= e($status) ?>" <?= $row['inquiry_status'] === $status ? 'selected' : '' ?>><?= e($status) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <label for="response-<?= (int) $row['inquiry_id'] ?>">Response</label>
                    <textarea id="response-<?= (int) $row['inquiry_id'] ?>" name="response_message" rows="3" maxlength="2000"><?= e($row['response_message'] ?? '') ?></textarea>
                    <button type="submit" class="btn btn-sm">Save</button>
                </form>
            </td>
        </tr>
    <?php endforeach; ?>
    </tbody>
</table></div>
<?php page_footer();
