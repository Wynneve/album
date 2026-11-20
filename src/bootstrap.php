<?php
declare(strict_types=1);

require dirname(__DIR__) . '/vendor/autoload.php';

use Illuminate\Container\Container;
use Illuminate\Database\Capsule\Manager as Capsule;
use Illuminate\Events\Dispatcher;

$capsule = new Capsule;

$capsule->addConnection([
    'driver'    => 'mysql',
    'host'      => getenv('DB_HOST') ?: 'db',
    'port'      => getenv('DB_PORT') ?: '3306',
    'database'  => getenv('DB_NAME'),
    'username'  => getenv('DB_USER'),
    'password'  => getenv('DB_PASSWORD'),
    'charset'   => 'utf8mb4',
    'collation' => 'utf8mb4_unicode_ci',
    'engine'    => 'InnoDB',
]);

$capsule->setEventDispatcher(new Dispatcher(new Container));
$capsule->setAsGlobal();
$capsule->bootEloquent();

session_start();
global $USER;
if($_SESSION['userId'] ?? null) {
    $USER = \App\Models\User::find($_SESSION['userId']);
    if(empty($USER)) {
        unset($_SESSION['userId']);
        unset($USER);
    }
} else {
    unset($USER);
}