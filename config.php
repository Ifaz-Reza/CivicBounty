<?php
//location of DB
define('DB_HOST', '127.0.0.1');
define('DB_PORT', '3306');
define('DB_NAME', 'cb_build');
define('DB_USER', 'root');
define('DB_PASS', '');

// Time zone
date_default_timezone_set('Asia/Dhaka');
define('DB_TIMEZONE', '+06:00');

define('BASE_URL', '');   //Server: root of localhost:9000

//Step 6 Starts:
define('UPLOAD_MAX_BYTES', 3 * 1024 * 1024);   
define('DUPLICATE_RADIUS_M', 100);             