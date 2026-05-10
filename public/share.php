<?php

require __DIR__ . '/../lib/bootstrap.php';
require __DIR__ . '/../lib/layout.php';

$staff = current_staff();

$docId = (int) ($_GET['doc'] ?? 0);

$stmt = db()->prepare('SELECT * FROM documents WHERE id = ?');
$stmt->execute([$docId]);
$doc = $stmt->fetch();

if (!$doc) {
    http_response_code(404);
    render_header('Not found', $staff);
    ?>
    <div class="banner banner-error">Document not found.</div>
    <p><a href="/admin.php" class="back-link">← back to admin</a></p>
    <?php
    render_footer();
    exit;
}

$error = null;
$created_token = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim($_POST['email'] ?? '');

    if ($email === '') {
        $error = 'Recipient email is required.';
    } else {
        $token = random_token();

        $stmt = db()->prepare('
            INSERT INTO shares (document_id, token, recipient_email)
            VALUES (?, ?, ?)
        ');

        $stmt->execute([
            $doc['id'],
            $token,
            $email,
        ]);

        $shareId = (int) db()->lastInsertId();

        audit_log('create', 'share', $shareId, [
            'document_id' => $doc['id'],
            'public_id' => $doc['public_id'] ?? null,
            'title' => $doc['title'],
            'recipient_email' => $email,
            'publish_at' => $doc['publish_at'] ?? null,
        ]);

        $created_token = $token;
    }
}

render_header('Share · ' . $doc['title'], $staff);
?>

<a href="/admin.php" class="back-link">← back to admin</a>

<h1 class="page-title">Share "<?= h($doc['title']) ?>"</h1>
<p class="page-subtitle">Generate a one-time link for a recipient.</p>

<?php if (!empty($doc['public_id'])): ?>
    <p class="meta">Readable ID: <?= h($doc['public_id']) ?></p>
<?php endif ?>

<?php if (!empty($doc['publish_at'])): ?>
    <p class="meta">Scheduled publish time: <?= h($doc['publish_at']) ?></p>
<?php else: ?>
    <p class="meta">Publishing: Immediate</p>
<?php endif ?>

<?php if ($error): ?>
    <div class="banner banner-error"><?= h($error) ?></div>
<?php endif ?>

<?php if ($created_token): ?>
    <div class="banner banner-success">
        Share link ready:
        <code>http://<?= h($_SERVER['HTTP_HOST']) ?>/view.php?token=<?= h($created_token) ?></code>
    </div>

    <?php if (!empty($doc['publish_at']) && strtotime($doc['publish_at']) > time()): ?>
        <div class="banner">
            This document is scheduled for later. Recipients can open the link now, but they will see a not-yet-available message until the publish time.
        </div>
    <?php endif ?>
<?php endif ?>

<section class="card">
    <h2 class="card-title">Create share link</h2>

    <form method="post">
        <div class="form-field">
            <label for="email">Recipient email</label>
            <input type="email" id="email" name="email" required>
        </div>

        <button type="submit" class="btn">Generate link</button>
    </form>
</section>

<?php render_footer(); ?>