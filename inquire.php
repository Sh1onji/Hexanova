<?php
require_once __DIR__ . '/includes/layout.php';

$errors = [];
$form = ['fullname' => '', 'email' => '', 'questions' => ''];

if (is_post()) {
    csrf_check();
    $form = [
        'fullname' => post_str('fullname', 100),
        'email' => post_str('email', 100),
        'questions' => post_str('questions', 2000),
    ];

    if (strlen($form['fullname']) < 2) {
        $errors[] = 'Please enter at least 2 characters for your name.';
    }
    if (!filter_var($form['email'], FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Please enter a valid email address.';
    }
    if (strlen($form['questions']) < 10) {
        $errors[] = 'Please enter a slightly longer question (at least 10 characters).';
    }

    if (!$errors) {
        try {
            $stmt = db()->prepare(
                'INSERT INTO inquiry (name, email, message) VALUES (:name, :email, :message)'
            );
            $stmt->execute([
                ':name' => $form['fullname'],
                ':email' => $form['email'],
                ':message' => $form['questions'],
            ]);
            flash_set('ok', 'Your inquiry has been recorded. Our agents will reach out to you.');
            redirect('/inquire.php');
        } catch (PDOException $ex) {
            error_log($ex->getMessage());
            $errors[] = 'Could not save your inquiry. Please try again.';
        }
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

    <!-- Header -->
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

    <!-- Inquire Main Section -->
    <section class="inquire-section">
        <div class="inquire-card">
            <div class="form-header">
                <span class="subTitle">Teyvat Expeditions</span>
                <h2 class="Title">Send Us an Inquiry</h2>
                <p class="text">Have a question about our journeys across the nations? Leave your details below and our agents will get back to you.</p>
            </div>

            <?php site_flash(); ?>
            <?php foreach ($errors as $error): ?>
                <p class="text inquiry-error" role="alert"><?= e($error) ?></p>
            <?php endforeach; ?>

            <form action="inquire.php" method="post" class="inquire-form">
                <?= csrf_field() ?>
                <div class="form-group">
                    <label for="fullname">Name</label>
                    <input type="text" id="fullname" name="fullname" value="<?= e($form['fullname']) ?>" placeholder="e.g. Lumine" minlength="2" maxlength="100" required>
                </div>

                <div class="form-group">
                    <label for="email">Email</label>
                    <input type="email" id="email" name="email" value="<?= e($form['email']) ?>" placeholder="traveler@adventurersguild.com" maxlength="100" required>
                </div>

                <div class="form-group">
                    <label for="questions">Questions</label>
                    <textarea id="questions" name="questions" rows="5" minlength="10" maxlength="2000" placeholder="Ask us anything about destinations, packages, or travel plans..." required><?= e($form['questions']) ?></textarea>
                </div>

                <button type="submit" class="submit-btn">Send Inquiry</button>
            </form>
        </div>

        <!-- Footer -->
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
