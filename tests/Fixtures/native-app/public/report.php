<?php
$columns = ['id', 'name', 'total'];

// Legacy argument order, removed in PHP 8.
echo implode($columns, ',');
