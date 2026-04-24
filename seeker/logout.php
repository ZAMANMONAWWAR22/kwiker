<?php
require_once '../config/auth.php';
unset($_SESSION['booking']);
$_SESSION = [];
session_destroy();
header('Location: /kwiker/login.php');
exit;
