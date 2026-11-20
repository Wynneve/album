<?php
require dirname(__DIR__) . '/src/bootstrap.php';
global $USER;

if(!empty($USER)) {
    header('Location: /dashboard.php');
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
            header('Location: /dashboard.php');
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
    <title>Регистрация</title>
    <style>
        * {
            box-sizing: border-box;
        }

        body {
            display: grid;
            min-height: 100vh;
            margin: 0;
            padding: 1rem;
            place-items: center;
            font-family: system-ui, sans-serif;
            background: #f3f4f6;
            color: #1f2937;
        }

        main {
            width: min(100%, 24rem);
            padding: 2rem;
            border-radius: 0.75rem;
            background: #fff;
            box-shadow: 0 4px 16px rgb(0 0 0 / 10%);
        }

        h1 {
            margin: 0 0 1.5rem;
            text-align: center;
        }

        label {
            display: block;
            margin: 1rem 0 0.4rem;
            font-weight: 600;
        }

        input {
            width: 100%;
            padding: 0.7rem;
            border: 1px solid #9ca3af;
            border-radius: 0.4rem;
            font: inherit;
        }

        button {
            width: 100%;
            margin-top: 1.5rem;
            padding: 0.75rem;
            border: 0;
            border-radius: 0.4rem;
            background: #2563eb;
            color: #fff;
            font: inherit;
            font-weight: 600;
            cursor: pointer;
        }

        button:hover {
            background: #1d4ed8;
        }

        .error {
            color: #b91c1c;
        }

        .login-link {
            margin: 1rem 0 0;
            text-align: center;
        }
    </style>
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
    <p class="login-link"><a href="/login.php">Уже есть аккаунт? Войти</a></p>
</main>
</body>
</html>
