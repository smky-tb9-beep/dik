<?php
require __DIR__ . '/../src/app.php';
csrf_check();
user_logout();
redirect('index.php');
