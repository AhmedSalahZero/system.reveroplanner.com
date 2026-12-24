<?php

// The small PHP server speaks http only. https.js puts https in front of it; this tells the application so,
// the way a web server with a certificate does (it is not a proxy that has to be trusted).
$_SERVER['HTTPS'] = 'on';

return require dirname(__DIR__, 3) . '/vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php';
