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
    $db = new mysqli($config['host'], $config['user'], $config['password'], 'university');
    $db->set_charset('utf8mb4');
    $rows = $db->query('SELECT * FROM student ORDER BY student_id')->fetch_all(MYSQLI_ASSOC);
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
            $db->execute_query('DELETE FROM student WHERE student_id = ?', [$id]);
            $_SESSION['message'] = 'Student deleted.';
        } elseif ($action === 'save') {
            $data = [];
            foreach ($fields as $key => [$label, $limit]) {
                $data[$key] = is_string($_POST[$key] ?? null) ? trim($_POST[$key]) : '';
            }
            foreach ($fields as $key => [$label, $limit]) {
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
            // Only server-defined column names enter SQL. Bind every submitted value.
            $keys = array_keys($fields);
            $values = array_values($data);
            if ($id) {
                $set = implode(' = ?, ', $keys) . ' = ?';
                $db->execute_query("UPDATE student SET $set WHERE student_id = ?", [...$values, $id]);
            } else {
                $columns = implode(', ', $keys);
                $marks = implode(', ', array_fill(0, count($keys), '?'));
                $db->execute_query("INSERT INTO student ($columns) VALUES ($marks)", $values);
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
*{box-sizing:border-box}body{margin:4vw auto;padding:0 3%;max-width:1500px;background:#f3f6fa;color:#152942;font:16px system-ui}
section{background:white;padding:22px;border:1px solid #dce3ed;border-radius:14px;margin:20px 0;overflow:auto}
h2{font-size:19px;margin:0 0 16px}.grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,245px),1fr));gap:14px;margin-bottom:18px}
input,button{font:inherit;border-radius:6px;padding:9px}input{display:block;width:100%;border:1px solid #a2afbf;margin-top:5px}
button{cursor:pointer;background:#075e59;color:white;border:0}a{color:#1357a1;margin:0 10px}
table{border-collapse:collapse;width:100%;font-size:14px;white-space:nowrap}th,td{text-align:left;padding:12px;border-bottom:1px solid #e5eaf1}
th{background:#eef3fa}td form{display:inline}td button,[role=alert]{color:#a12333;background:#fff1f2}p{padding:12px;background:#ddf6ed}
</style>
<main>
<h1>Student directory</h1>
<?php if ($message): ?><p role="status"><?= h($message) ?></p><?php endif ?>
<?php if ($error): ?><p role="alert"><?= h($error) ?></p><?php endif ?>
<section>
<h2><?= $id ? "Edit student #$id" : 'Add student' ?></h2>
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
<table>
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
</tbody></table>
<?php if (!$rows): ?>No students yet. Add the first student above.<?php endif ?>
</section>
</main>
</html>
