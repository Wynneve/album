<?php

require dirname(__DIR__) . '/src/bootstrap.php';
use App\Models\User;

global $USER;

if(!empty($USER)) {
    header('Location: /personal.php');
    exit;
}

if($_SERVER['REQUEST_METHOD'] === 'POST') {
    $callsign = $_POST['callsign'] ?? '';
    $password = $_POST['password'] ?? '';

    $user = User::where('callsign', $callsign)->first();
    if($user && password_verify($password, $user->password_hash)) {
        $_SESSION['userId'] = $user->id;
        header('Location: /personal.php');
        exit;
    } else {
        $error = 'Неверный позывной или пароль.';
    }
}

?>
<!doctype html>
<html lang="ru">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link rel="stylesheet" href="/styles/auth.css">
    <title>Вход</title>
</head>
<body>
<main>
    <h1>Вход</h1>
    <?php if(!empty($error)): ?>
        <p class="error" role="alert"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></p>
    <?php endif; ?>
    <form method="post" action="/login.php">
        <label for="callsign">Позывной</label>
        <input id="callsign" name="callsign" type="text" autocomplete="username" required autofocus>

        <label for="password">Пароль</label>
        <input id="password" name="password" type="password" autocomplete="current-password" required>

        <button type="submit">Войти</button>
    </form>
    <p class="page-link"><a href="/register.php">Зарегистрироваться</a></p>
</main>
</body>
</html>

