<?php

require __DIR__ . '/../lib/bootstrap.php';

system('php ' . escapeshellarg(__DIR__ . '/../seed.php') . ' > /dev/null', $rc);
if ($rc !== 0) {
    fwrite(STDERR, "seed failed\n");
    exit(1);
}

$pass = 0;
$fail = 0;

function test(string $name, callable $fn): void {
    global $pass, $fail;

    try {
        $fn();
        echo "  [ok] {$name}\n";
        $pass++;
    } catch (Throwable $e) {
        echo "  [FAIL] {$name}: " . $e->getMessage() . "\n";
        $fail++;
    }
}

function assert_true($cond, string $msg = ''): void {
    if (!$cond) {
        throw new RuntimeException($msg !== '' ? $msg : 'expected true');
    }
}

echo "\nRunning tests:\n";

test('seeded share link resolves to the seeded document', function () {
    $stmt = db()->prepare('
        SELECT d.title
        FROM shares s
        JOIN documents d ON d.id = s.document_id
        LIMIT 1
    ');
    $stmt->execute();

    $row = $stmt->fetch();

    assert_true($row !== false, 'expected the seeded share to resolve');
    assert_true($row['title'] === 'Welcome Packet', 'unexpected title: ' . var_export($row['title'], true));
});

test('seeded document has a human-readable public id', function () {
    $stmt = db()->prepare('
        SELECT public_id
        FROM documents
        WHERE title = ?
        LIMIT 1
    ');
    $stmt->execute(['Welcome Packet']);

    $row = $stmt->fetch();

    assert_true($row !== false, 'expected seeded document to exist');
    assert_true(!empty($row['public_id']), 'expected public_id to be set');
    assert_true(str_starts_with($row['public_id'], 'welcome-packet-'), 'expected readable public id prefix');
});

test('documents can be scheduled for future publishing', function () {
    $staff = current_staff();
    $publishAt = date('Y-m-d H:i:s', time() + 3600);
    $publicId = generate_public_id('Future Packet');

    $stmt = db()->prepare('
        INSERT INTO documents (title, body, created_by, publish_at, public_id)
        VALUES (?, ?, ?, ?, ?)
    ');

    $stmt->execute([
        'Future Packet',
        'This document should not be visible yet.',
        $staff['id'],
        $publishAt,
        $publicId,
    ]);

    $docId = (int) db()->lastInsertId();

    $stmt = db()->prepare('
        SELECT *
        FROM documents
        WHERE id = ?
    ');
    $stmt->execute([$docId]);

    $doc = $stmt->fetch();

    assert_true($doc !== false, 'expected scheduled document to exist');
    assert_true($doc['publish_at'] === $publishAt, 'expected publish_at to be saved');
    assert_true(document_is_available($doc) === false, 'future document should not be available yet');
});

test('documents without publish time are available immediately', function () {
    $staff = current_staff();
    $publicId = generate_public_id('Immediate Packet');

    $stmt = db()->prepare('
        INSERT INTO documents (title, body, created_by, publish_at, public_id)
        VALUES (?, ?, ?, ?, ?)
    ');

    $stmt->execute([
        'Immediate Packet',
        'This document should be available immediately.',
        $staff['id'],
        null,
        $publicId,
    ]);

    $docId = (int) db()->lastInsertId();

    $stmt = db()->prepare('
        SELECT *
        FROM documents
        WHERE id = ?
    ');
    $stmt->execute([$docId]);

    $doc = $stmt->fetch();

    assert_true($doc !== false, 'expected immediate document to exist');
    assert_true(document_is_available($doc) === true, 'document without publish_at should be available immediately');
});

test('documents scheduled in the past are available', function () {
    $staff = current_staff();
    $publishAt = date('Y-m-d H:i:s', time() - 3600);
    $publicId = generate_public_id('Past Packet');

    $stmt = db()->prepare('
        INSERT INTO documents (title, body, created_by, publish_at, public_id)
        VALUES (?, ?, ?, ?, ?)
    ');

    $stmt->execute([
        'Past Packet',
        'This document should already be available.',
        $staff['id'],
        $publishAt,
        $publicId,
    ]);

    $docId = (int) db()->lastInsertId();

    $stmt = db()->prepare('
        SELECT *
        FROM documents
        WHERE id = ?
    ');
    $stmt->execute([$docId]);

    $doc = $stmt->fetch();

    assert_true($doc !== false, 'expected past scheduled document to exist');
    assert_true(document_is_available($doc) === true, 'past scheduled document should be available');
});

test('documents can have human-readable public ids', function () {
    $publicId = generate_public_id('Employee Onboarding Packet');

    assert_true(str_starts_with($publicId, 'employee-onboarding-packet-'), 'expected readable public id prefix');
    assert_true(strlen($publicId) <= 50, 'expected short readable public id');
});

test('generated public ids are unique', function () {
    $first = generate_public_id('Duplicate Title');
    $second = generate_public_id('Duplicate Title');

    assert_true($first !== $second, 'expected generated public ids to be unique');
});

test('document title search finds partial case-insensitive matches', function () {
    $staff = current_staff();
    $publicId = generate_public_id('Employee Onboarding Packet');

    $stmt = db()->prepare('
        INSERT INTO documents (title, body, created_by, public_id)
        VALUES (?, ?, ?, ?)
    ');

    $stmt->execute([
        'Employee Onboarding Packet',
        'Searchable body',
        $staff['id'],
        $publicId,
    ]);

    $stmt = db()->prepare('
        SELECT title
        FROM documents
        WHERE lower(title) LIKE lower(?)
    ');

    $stmt->execute(['%onboarding%']);
    $row = $stmt->fetch();

    assert_true($row !== false, 'expected search to find matching document');
    assert_true($row['title'] === 'Employee Onboarding Packet', 'unexpected search result');
});

test('document title search returns no rows when nothing matches', function () {
    $stmt = db()->prepare('
        SELECT title
        FROM documents
        WHERE lower(title) LIKE lower(?)
    ');

    $stmt->execute(['%definitely-not-a-real-document-title%']);
    $row = $stmt->fetch();

    assert_true($row === false, 'expected no matching search result');
});

test('document creation can be audit logged with scheduling details', function () {
    $staff = current_staff();
    $publishAt = date('Y-m-d H:i:s', time() + 7200);
    $publicId = generate_public_id('Audited Packet');

    $stmt = db()->prepare('
        INSERT INTO documents (title, body, created_by, publish_at, public_id)
        VALUES (?, ?, ?, ?, ?)
    ');

    $stmt->execute([
        'Audited Packet',
        'Audit body',
        $staff['id'],
        $publishAt,
        $publicId,
    ]);

    $docId = (int) db()->lastInsertId();

    audit_log('create', 'document', $docId, [
        'title' => 'Audited Packet',
        'public_id' => $publicId,
        'publish_at' => $publishAt,
    ]);

    audit_log('schedule', 'document', $docId, [
        'publish_at' => $publishAt,
    ]);

    $stmt = db()->prepare('
        SELECT *
        FROM audit_log
        WHERE entity_type = ?
        AND entity_id = ?
        ORDER BY id DESC
    ');

    $stmt->execute(['document', $docId]);
    $rows = $stmt->fetchAll();

    assert_true(count($rows) >= 2, 'expected document create and schedule audit rows');

    $actions = array_column($rows, 'action');

    assert_true(in_array('create', $actions, true), 'expected document create audit row');
    assert_true(in_array('schedule', $actions, true), 'expected document schedule audit row');
});

test('share creation can be audit logged with document details', function () {
    $staff = current_staff();
    $publicId = generate_public_id('Shared Audit Packet');

    $stmt = db()->prepare('
        INSERT INTO documents (title, body, created_by, public_id)
        VALUES (?, ?, ?, ?)
    ');

    $stmt->execute([
        'Shared Audit Packet',
        'Share audit body',
        $staff['id'],
        $publicId,
    ]);

    $docId = (int) db()->lastInsertId();
    $token = random_token();
    $email = 'audit-recipient@example.com';

    $stmt = db()->prepare('
        INSERT INTO shares (document_id, token, recipient_email)
        VALUES (?, ?, ?)
    ');

    $stmt->execute([
        $docId,
        $token,
        $email,
    ]);

    $shareId = (int) db()->lastInsertId();

    audit_log('create', 'share', $shareId, [
        'document_id' => $docId,
        'public_id' => $publicId,
        'title' => 'Shared Audit Packet',
        'recipient_email' => $email,
        'publish_at' => null,
    ]);

    $stmt = db()->prepare('
        SELECT *
        FROM audit_log
        WHERE entity_type = ?
        AND entity_id = ?
        AND action = ?
        LIMIT 1
    ');

    $stmt->execute(['share', $shareId, 'create']);
    $row = $stmt->fetch();

    assert_true($row !== false, 'expected share create audit row');
});

echo "\n{$pass} passed, {$fail} failed.\n";
exit($fail > 0 ? 1 : 0);