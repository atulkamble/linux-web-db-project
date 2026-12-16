<?php
declare(strict_types=1);
session_start();
$_SESSION['token'] ??= bin2hex(random_bytes(32));
$token = $_SESSION['token'];
$fields = [
    'first_name' => ['First name', 50], 'last_name' => ['Last name', 50],
    'age' => ['Age', 3], 'gender' => ['Gender', 10],
    'department' => ['Department', 50], 'email' => ['Email', 100],
    'phone' => ['Phone', 15], 'city' => ['City', 50],
    'admission_date' => ['Admission date', 10],
];
function h($value): string {
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
$message = $_SESSION['message'] ?? '';
unset($_SESSION['message']);
$error = '';
$id = 0;
$data = [];
$rows = [];
try {
    mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
    $config = require '/etc/university-db.php';
    $db = new mysqli($config['host'], $config['user'], $config['password'], $config['database'] ?? 'university', $config['port'] ?? 3306);
    $db->set_charset('utf8mb4');
    $rows = $db->query('SELECT * FROM students ORDER BY student_id')->fetch_all(MYSQLI_ASSOC);
    $post = $_SERVER['REQUEST_METHOD'] === 'POST';
    if ($post && (!is_string($_POST['token'] ?? null) || !hash_equals($token, $_POST['token']))) {
        http_response_code(403);
        exit('Session expired. Reload the directory.');
    }
    $id = filter_var($post ? ($_POST['id'] ?? '') : ($_GET['edit'] ?? 0), FILTER_VALIDATE_INT);
    $action = $post ? ($_POST['action'] ?? '') : 'view';
    if ($id === false || $id < 0 || ($id === 0 && $action === 'delete')) {
        throw new InvalidArgumentException('Invalid student ID.');
    }
    if ($id) {
        $data = array_column($rows, null, 'student_id')[$id] ?? [];
        if (!$data) {
            $id = 0;
            throw new InvalidArgumentException('Student no longer exists.');
        }
    }
    if ($post) {
        if ($action === 'delete') {
            $db->execute_query('DELETE FROM students WHERE student_id = ?', [$id]);
            $_SESSION['message'] = 'Student deleted.';
        } elseif ($action === 'save') {
            $data = [];
            foreach ($fields as $key => [$label, $limit]) {
                $data[$key] = is_string($_POST[$key] ?? null) ? trim($_POST[$key]) : '';
                if ($data[$key] === '' || mb_strlen($data[$key]) > $limit) {
                    throw new InvalidArgumentException("Enter a valid $label (up to $limit characters).");
                }
            }
            $date = $data['admission_date'];
            if (!filter_var($data['email'], FILTER_VALIDATE_EMAIL)
                || !preg_match('/^[1-9][0-9]{0,2}$/D', $data['age']) || (int)$data['age'] > 120
                || !preg_match('/^[+]?[0-9][0-9 -]{5,14}$/D', $data['phone'])
                || !preg_match('/^[1-9][0-9]{3}-[0-9]{2}-[0-9]{2}$/D', $date)
                || !checkdate((int)substr($date,5,2), (int)substr($date,8), (int)substr($date,0,4))) {
                throw new InvalidArgumentException('Check email, age (1–120), phone and admission date.');
            }
            // Prepared queries keep student input separate from SQL.
            $values = array_values($data);
            if ($id) {
                $db->execute_query(
                    'UPDATE students SET first_name=?, last_name=?, age=?, gender=?, department=?, email=?, phone=?, city=?, admission_date=? WHERE student_id=?',
                    [...$values, $id]
                );
            } else {
                $db->execute_query(
                    'INSERT INTO students (first_name,last_name,age,gender,department,email,phone,city,admission_date) VALUES (?,?,?,?,?,?,?,?,?)',
                    $values
                );
            }
            $_SESSION['message'] = $id ? 'Student updated.' : 'Student added.';
        } else {
            throw new InvalidArgumentException('Unknown operation.');
        }
        header('Location: index.php', true, 303);
        exit;
    }
} catch (InvalidArgumentException $e) {
    http_response_code(422);
    $error = $e->getMessage();
} catch (Throwable $e) {
    error_log('Student directory: ' . get_class($e) . ' code ' . $e->getCode());
    http_response_code(503);
    exit('Directory unavailable. Check the Apache error log and database settings.');
}
?>
<!doctype html>
<html lang="en">
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Student directory</title>
<style>
* { box-sizing: border-box; }
body { margin: 0; background: #f1f5f9; color: #17233a; font: 15px system-ui, sans-serif; }
main { max-width: 1500px; margin: auto; padding: 32px 24px; }
.hero { background: #14243d; color: white; border-radius: 18px; padding: 30px; display: flex; align-items: center; justify-content: space-between; gap: 20px; flex-wrap: wrap; }
.hero h1 { margin: 6px 0; font-size: clamp(26px,4vw,36px); letter-spacing: -1px; }
.hero p { margin: 0; color: #cbd5e1; }
.eyebrow { font-size: 11px; letter-spacing: 2px; font-weight: 700; color: #99f6e4; }
.stat { background: #ffffff12; border: 1px solid #ffffff30; padding: 16px 24px; border-radius: 12px; }
.stat strong { display: block; font-size: 30px; }
section { background: white; padding: 24px; border: 1px solid #e2e8f0; border-radius: 16px; margin: 24px 0; box-shadow: 0 4px 18px #14243d08; }
h2 { font-size: 20px; margin: 0 0 6px; }
.subtitle { color: #64748b; margin: 0 0 20px; }
.grid { display: grid; grid-template-columns: repeat(auto-fit,minmax(min(100%,240px),1fr)); gap: 18px; margin-bottom: 22px; }
label { font-size: 13px; font-weight: 600; }
input,button { font: inherit; border-radius: 8px; padding: 11px 14px; }
input { display: block; width: 100%; border: 1px solid #cbd5e1; margin-top: 7px; background: #f8fafc; color: #17233a; }
input:focus { outline: 2px solid #0d9488; outline-offset: 2px; background: white; }
button { cursor: pointer; background: #0f766e; color: white; border: 0; font-weight: 600; }
button:hover { filter: brightness(.92); }
a { color: #0f766e; margin: 0 10px; font-weight: 600; text-decoration: none; }
a:hover { text-decoration: underline; }
.table-wrap { overflow-x: auto; }
table { border-collapse: collapse; width: 100%; font-size: 13px; white-space: nowrap; }
th,td { text-align: left; padding: 14px 12px; border-bottom: 1px solid #e2e8f0; }
th { background: #f1f5f9; color: #475569; font-size: 12px; }
tbody tr:hover { background: #f8fafc; }
td form { display: inline; }
td button { color: #b91c1c; background: #fef2f2; padding: 7px 10px; }
[role=alert], [role=status] { padding: 14px; border-radius: 10px; }
[role=alert] { color: #991b1b; background: #fee2e2; }
[role=status] { color: #065f46; background: #d1fae5; }
footer { text-align: center; color: #64748b; font-size: 12px; padding: 12px; }
@media(max-width:600px) { main { padding: 16px 12px; } section,.hero { padding: 18px; } }
</style>
<main>
<header class="hero">
<div><small>University · Student management</small><h1>Student Directory</h1><div>Manage student records in one place.</div></div>
<div class="count"><strong><?= count($rows) ?></strong>Total students</div>
</header>
<?php if ($message): ?><p role="status"><?= h($message) ?></p><?php endif ?>
<?php if ($error): ?><p role="alert"><?= h($error) ?></p><?php endif ?>
<section>
<h2><?= $id ? "Edit student #$id" : 'Add student' ?></h2>
<p class="subtitle">Enter student information below.</p>
<form method="post" action="index.php">
<input type="hidden" name="token" value="<?= $token ?>">
<input type="hidden" name="id" value="<?= $id ?>">
<div class="grid">
<?php foreach ($fields as $key => [$label, $limit]):
$type = ['age'=>'number','email'=>'email','phone'=>'tel','admission_date'=>'date'][$key] ?? 'text'; ?>
<label><?= h($label) ?>
<input required name="<?= $key ?>" type="<?= $type ?>" maxlength="<?= $limit ?>"
    <?= $key === 'age' ? 'min="1" max="120"' : '' ?> value="<?= h($data[$key] ?? '') ?>"></label>
<?php endforeach ?>
</div>
<button name="action" value="save"><?= $id ? 'Save changes' : 'Add student' ?></button>
<a href="index.php"><?= $id ? 'Cancel' : 'Clear' ?></a>
</form>
</section>
<section>
<h2>Students (<?= count($rows) ?>)</h2>
<p class="subtitle">View, edit or delete student records.</p>
<div class="table-wrap"><table>
<thead><tr><th>ID</th><th>Actions</th>
<?php foreach ($fields as [$label]): ?><th><?= h($label) ?></th><?php endforeach ?>
</tr></thead>
<tbody>
<?php foreach ($rows as $row): ?>
<tr><td><?= (int)$row['student_id'] ?></td>
<td><a href="?edit=<?= (int)$row['student_id'] ?>">Edit</a>
<form method="post" action="index.php" onsubmit="return confirm('Delete student #<?= (int)$row['student_id'] ?> permanently?')">
<input type="hidden" name="token" value="<?= $token ?>">
<input type="hidden" name="id" value="<?= (int)$row['student_id'] ?>">
<button name="action" value="delete">Delete</button>
</form></td>
<?php foreach ($fields as $key => $_): ?><td><?= h($row[$key]) ?></td><?php endforeach ?>
</tr>
<?php endforeach ?>
</tbody></table></div>
<?php if (!$rows): ?>No students yet. Add the first student above.<?php endif ?>
</section>
<footer>University Student Management · PHP &amp; MySQL</footer>
<footer>Student Management System &middot; PHP + MySQL</footer>
</main>
</html>
