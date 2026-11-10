<?php
require __DIR__.'/../includes/helpers.php';

$qty = isset($_GET['qty']) ? $_GET['qty'] : 1;
header('Content-Type: application/json');
echo json_encode(['qty' => $qty, 'total' => money($qty * 9.99)]);
