<?php
require 'inc/db.php';
$_SESSION = []; session_destroy();
header('Location: index.php');
