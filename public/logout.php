<?php
require dirname(__DIR__) . '/src/bootstrap.php';

unset($_SESSION['userId']);
session_regenerate_id(true);

header('Location: /login.php');
exit;
