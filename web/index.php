<?php
declare(strict_types=1);

$columns = [
    'student_id' => 'ID',
    'first_name' => 'First Name',
    'last_name' => 'Last Name',
    'age' => 'Age',
    'gender' => 'Gender',
    'department' => 'Department',
    'email' => 'Email',
    'phone' => 'Phone',
    'city' => 'City',
    'admission_date' => 'Admission Date',
];

$error = false;
try {
    $config = require '/etc/university-db.php';
    mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
    $db = new mysqli($config['host'], $config['user'], $config['password'], 'university');
    $db->set_charset('utf8mb4');
    $students = $db->query(
        'SELECT ' . implode(', ', array_keys($columns)) . ' FROM student ORDER BY student_id'
    );
} catch (Throwable $exception) {
    error_log('University directory unavailable: ' . get_class($exception));
    http_response_code(503);
    $error = true;
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>University Student Directory</title>
    <style>
        body { font: 1rem system-ui, sans-serif; margin: 2rem; background: #f4f6fa; color: #17233b; }
        .table-wrapper { overflow-x: auto; }
        table { width: 100%; border-collapse: collapse; background: white; }
        th, td { text-align: left; padding: .75rem; border-bottom: 1px solid #dce3ee; }
        th { background: #17478a; color: white; }
    </style>
</head>
<body>
<main>
    <h1>University Student Directory</h1>
    <?php if ($error): ?>
        <p>The student directory is temporarily unavailable.</p>
    <?php elseif ($students->num_rows === 0): ?>
        <p>No student records found.</p>
    <?php else: ?>
        <div class="table-wrapper" tabindex="0" role="region" aria-label="Student records">
            <table aria-label="Students">
                <thead><tr>
                    <?php foreach ($columns as $label): ?>
                        <th scope="col"><?= $label ?></th>
                    <?php endforeach; ?>
                </tr></thead>
                <tbody>
                <?php while ($student = $students->fetch_assoc()): ?>
                    <tr>
                    <?php foreach ($columns as $field => $label): ?>
                        <td><?= htmlspecialchars((string) $student[$field], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></td>
                    <?php endforeach; ?>
                    </tr>
                <?php endwhile; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</main>
</body>
</html>
