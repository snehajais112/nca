<?php
session_start();
unset($_SESSION['student_id']);
session_regenerate_id(true);
header('Location: login.php');
exit;
