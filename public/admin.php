<?php

require __DIR__ . '/../lib/bootstrap.php';
require __DIR__ . '/../lib/layout.php';

$staff = current_staff();
$error = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $title = trim($_POST['title'] ?? '');
    $body = trim($_POST['body'] ?? '');
    $publishAt = normalize_datetime_local($_POST['publish_at'] ?? null);

    if ($title === '' || $body === '') {
        $error = 'Title and body are required.';
    } else {
        $publicId = generate_public_id($title);

        $stmt = db()->prepare('
            INSERT INTO documents (title, body, created_by, publish_at, public_id)
            VALUES (?, ?, ?, ?, ?)
        ');

        $stmt->execute([
            $title,
            $body,
            $staff['id'],
            $publishAt,
            $publicId,
        ]);

        $docId = (int) db()->lastInsertId();

        audit_log('create', 'document', $docId, [
            'title' => $title,
            'public_id' => $publicId,
            'publish_at' => $publishAt,
        ]);

        if ($publishAt !== null) {
            audit_log('schedule', 'document', $docId, [
                'publish_at' => $publishAt,
            ]);
        }

        header('Location: /admin.php?created=' . $docId);
        exit;
    }
}

$q = trim($_GET['q'] ?? '');

if ($q !== '') {
    $stmt = db()->prepare('
        SELECT d.*, s.name AS creator_name
        FROM documents d
        JOIN staff s ON s.id = d.created_by
        WHERE lower(d.title) LIKE lower(?)
        ORDER BY d.created_at DESC
    ');
    $stmt->execute(['%' . $q . '%']);
    $docs = $stmt->fetchAll();
} else {
    $docs = db()->query('
        SELECT d.*, s.name AS creator_name
        FROM documents d
        JOIN staff s ON s.id = d.created_by
        ORDER BY d.created_at DESC
    ')->fetchAll();
}

render_header('Admin', $staff);
?>

<h1 class="page-title">Admin</h1>
<p class="page-subtitle">Create documents, schedule publishing, search by title, and generate share links for recipients.</p>

<?php if (!empty($_GET['created'])): ?>
    <div class="banner banner-success">Document #<?= (int) $_GET['created'] ?> created.</div>
<?php endif ?>

<?php if ($error): ?>
    <div class="banner banner-error"><?= h($error) ?></div>
<?php endif ?>

<section class="card">
    <h2 class="card-title">New document</h2>

    <form method="post">
        <div class="form-field">
            <label for="title">Title</label>
            <input type="text" id="title" name="title" required>
        </div>

        <div class="form-field">
            <label for="body">Body</label>
            <textarea id="body" name="body" required></textarea>
        </div>

        <div class="form-field">
            <label for="publish_at">Publish at optional</label>
            <input type="datetime-local" id="publish_at" name="publish_at">
        </div>

        <button type="submit" class="btn">Create document</button>
    </form>
</section>

<section class="card">
    <h2 class="card-title">Find document to share</h2>

    <form method="get" action="/admin.php">
        <div class="form-field">
            <label for="q">Search by title</label>
            <input
                type="search"
                id="q"
                name="q"
                value="<?= h($q) ?>"
                placeholder="Example: welcome, onboarding, packet"
            >
        </div>

        <button type="submit" class="btn">Search</button>

        <?php if ($q !== ''): ?>
            <a href="/admin.php" class="btn-link">Clear search</a>
        <?php endif ?>
    </form>
</section>

<section class="card">
    <h2 class="card-title">Documents</h2>

    <?php if ($q !== ''): ?>
        <p class="page-subtitle">Showing results for “<?= h($q) ?>”.</p>
    <?php endif ?>

    <?php if (empty($docs)): ?>
        <?php if ($q !== ''): ?>
            <p class="empty">No documents found for “<?= h($q) ?>”.</p>
        <?php else: ?>
            <p class="empty">No documents yet.</p>
        <?php endif ?>
    <?php else: ?>
        <table class="data">
            <thead>
                <tr>
                    <th>Readable ID</th>
                    <th>Title</th>
                    <th>Creator</th>
                    <th>Publish at</th>
                    <th>Created</th>
                    <th></th>
                </tr>
            </thead>

            <tbody>
                <?php foreach ($docs as $d): ?>
                    <tr>
                        <td class="id">
                            <?= h($d['public_id'] ?? ('#' . $d['id'])) ?>
                        </td>

                        <td>
                            <?= h($d['title']) ?>
                        </td>

                        <td>
                            <?= h($d['creator_name']) ?>
                        </td>

                        <td>
                            <?= !empty($d['publish_at']) ? h($d['publish_at']) : 'Immediate' ?>
                        </td>

                        <td>
                            <?= h($d['created_at']) ?>
                        </td>

                        <td>
                            <a href="/share.php?doc=<?= (int) $d['id'] ?>" class="btn-link">Create share →</a>
                        </td>
                    </tr>
                <?php endforeach ?>
            </tbody>
        </table>
    <?php endif ?>
</section>

<?php render_footer(); ?>