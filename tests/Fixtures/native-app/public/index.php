<?php
require __DIR__.'/../includes/helpers.php';
?>
<h1>Shop</h1>
<ul>
    <li><a href="/user.php?id=1">User</a></li>
    <li><a href="/search.php?q=phone">Search</a></li>
    <li><a href="/price.php?qty=2">Price</a></li>
    <li><a href="/report.php">Report</a></li>
</ul>
<p>Today: <?= date('Y-m-d H:i:s') ?></p>
