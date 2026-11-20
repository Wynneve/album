<?php
require dirname(__DIR__) . '/src/bootstrap.php';
global $USER;

if(!empty($USER)) {
    header('Location: /personal.php');
    exit;
}

$callsign = '';
$error = '';

if($_SERVER['REQUEST_METHOD'] === 'POST') {
    $callsign = trim($_POST['callsign'] ?? '');
    $password = $_POST['password'] ?? '';

    if($callsign === '' || $password === '') {
        $error = 'Заполните все поля.';
    } elseif(strlen($callsign) > 20) {
        $error = 'Позывной не должен быть длиннее 20 символов.';
    } else {
        try {
            $user = \App\Models\User::create([
                'callsign' => $callsign,
                'password_hash' => password_hash($password, PASSWORD_DEFAULT),
            ]);
        } catch(\Illuminate\Database\QueryException $exception) {
            if((int) ($exception->errorInfo[1] ?? 0) !== 1062) {
                throw $exception;
            }

            $error = 'Пользователь с таким позывным уже зарегистрирован.';
        }

        if($error === '') {
            $_SESSION['userId'] = $user->id;
            header('Location: /personal.php');
            exit;
        }
    }
}

?>
<!doctype html>
<html lang="ru">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link rel="stylesheet" href="/styles/auth.css">
    <title>Регистрация</title>
</head>
<body>
<main>
    <h1>Регистрация</h1>
    <?php if($error !== ''): ?>
        <p class="error" role="alert"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></p>
    <?php endif; ?>
    <form method="post" action="/register.php">
        <label for="callsign">Позывной</label>
        <input id="callsign" name="callsign" type="text" maxlength="20" autocomplete="username" value="<?= htmlspecialchars($callsign, ENT_QUOTES, 'UTF-8') ?>" required autofocus>

        <label for="password">Пароль</label>
        <input id="password" name="password" type="password" autocomplete="new-password" required>

        <button type="submit">Зарегистрироваться</button>
    </form>
    <p class="page-link"><a href="/login.php">Уже есть аккаунт? Войти</a></p>
</main>
</body>
</html>
