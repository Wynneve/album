<?php
require dirname(__DIR__, 2) . '/src/bootstrap.php';

global $USER;

$respond = static function (array $payload, int $status = 200): never {
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(
        $payload,
        JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR
    );
    exit;
};

if(empty($USER)) {
    $respond(['error' => 'Необходимо войти в аккаунт.'], 401);
}
if($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    $respond(['error' => 'Метод не поддерживается.'], 405);
}
if(($_POST['action'] ?? null) !== 'save') {
    $respond(['error' => 'Неизвестное действие.'], 400);
}

$name = $_POST['name'] ?? null;
$password = $_POST['password'] ?? null;
if(!is_string($name) || !is_string($password)) {
    $respond(['error' => 'Некорректные данные.'], 400);
}

$name = trim($name);
if(preg_match('/\A.{0,100}\z/us', $name) !== 1) {
    $respond(['error' => 'Имя не должно быть длиннее 100 символов.'], 400);
}

$USER->name = $name === '' ? null : $name;
if($password !== '') {
    $USER->password_hash = password_hash($password, PASSWORD_DEFAULT);
}
$USER->save();

$respond(['updated' => true, 'message' => 'Данные сохранены.']);
