<?php
require_once __DIR__ . '/includes/layout.php';

$errors = [];
$old = ['fullname' => '', 'email' => '', 'questions' => ''];
$sent = isset($_GET['sent']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();

    // Hidden spam-trap field: real people leave it empty
    if (trim((string)($_POST['website'] ?? '')) !== '') {
        header('Location: inquire.php?sent=1');
        exit;
    }

    $old['fullname']  = trim((string)($_POST['fullname'] ?? ''));
    $old['email']     = trim((string)($_POST['email'] ?? ''));
    $old['questions'] = trim((string)($_POST['questions'] ?? ''));

    if (!preg_match("/^[\p{L}][\p{L} .'\-]{1,59}$/u", $old['fullname'])) {
        $errors[] = 'Please enter a valid name (2-60 characters: letters, spaces, . - \').';
    }
    if (mb_strlen($old['email']) > 100 || !filter_var($old['email'], FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Please enter a valid email address.';
    }
    $len = mb_strlen($old['questions']);
    if ($len < 10 || $len > 2000) {
        $errors[] = 'Your question must be 10 to 2000 characters.';
    }

    if (!$errors) {
        $stmt = db()->prepare('INSERT INTO inquiry (name, email, message) VALUES (:n, :e, :m)');
        $stmt->execute([':n' => $old['fullname'], ':e' => $old['email'], ':m' => $old['questions']]);
        header('Location: inquire.php?sent=1');
        exit;
    }
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="view-transition" content="same-origin">
    <link rel="stylesheet" href="css/inquire.css">
    <title>Inquire | Hexanova Agency</title>
</head>

<body>

    <header class="About">
        <div>
            <img src="images/Compass.webp" alt="Logo" class="logo">
        </div>

        <div class="header-text">
            Hexanova Agency
        </div>

        <nav class="nav">
            <a href="index.html">Home</a>
            <a href="about.html">About</a>
            <a href="index.html#nations">Nations</a>
            <span>Inquire</span>
        </nav>
    </header>

    <section class="inquire-section">
        <div class="inquire-card">
            <div class="form-header">
                <span class="subTitle">Teyvat Expeditions</span>
                <h2 class="Title">Send Us an Inquiry</h2>
                <p class="text">Have a question about our journeys across the nations? Leave your details below and our agents will get back to you.</p>
            </div>

            <?php if ($sent): ?>
                <p class="text" style="margin-top:1rem;">Thanks! Your inquiry has been recorded, and our agents will reach out to you.</p>
                <p class="text"><a href="inquire.php">Send another inquiry</a></p>
            <?php else: ?>
            <form method="post" action="inquire.php" class="inquire-form">
                <?= csrf_field() ?>

                <div style="position:absolute;left:-9999px;" aria-hidden="true">
                    <label>Leave this empty <input type="text" name="website" tabindex="-1" autocomplete="off"></label>
                </div>

                <div class="form-group">
                    <label for="fullname">Name</label>
                    <input type="text" id="fullname" name="fullname" maxlength="60" placeholder="e.g. Lumine" value="<?= e($old['fullname']) ?>" required>
                </div>

                <div class="form-group">
                    <label for="email">Email</label>
                    <input type="email" id="email" name="email" maxlength="100" placeholder="traveler@adventurersguild.com" value="<?= e($old['email']) ?>" required>
                </div>

                <div class="form-group">
                    <label for="questions">Questions</label>
                    <textarea id="questions" name="questions" rows="5" maxlength="2000" placeholder="Ask us anything about destinations, packages, or travel plans..." required><?= e($old['questions']) ?></textarea>
                </div>

                <button type="submit" class="submit-btn">Send Inquiry</button>

                <?php foreach ($errors as $err): ?>
                    <p class="text" style="color:#f38ba8;margin-top:0.75rem;"><?= e($err) ?></p>
                <?php endforeach; ?>
            </form>
            <?php endif; ?>
        </div>

        <footer>
            <div class="foot-left">
                <img src="images/HomepageIMG/Logo.png" alt="logo">
                <span>Teyvat Travel Agency</span>
            </div>

            <nav class="foot-nav" aria-label="Main navigation">
                <a href="index.html">Home</a>
                <a href="index.html#nations">Nations</a>
                <a href="about.html">About</a>
                <a href="inquire.php" class="linkpage">Inquire</a>
            </nav>

            <nav class="foot-socials" aria-label="Social media">
                <a href="https://discord.com/">Discord</a>
                <a href="https://twitter.com/">Twitter</a>
                <a href="https://www.instagram.com/">Instagram</a>
                <a href="https://www.youtube.com/">YouTube</a>
            </nav>
        </footer>
    </section>

</body>
</html>
