<?php
header('Content-Type: application/json');

$headers = function_exists('getallheaders') ? getallheaders() : [];

echo json_encode([
    'server_header_exists' => isset($_SERVER['HTTP_AUTHORIZATION']),
    'redirect_header_exists' => isset($_SERVER['REDIRECT_HTTP_AUTHORIZATION']),
    'getallheaders_authorization_exists' => isset($headers['Authorization']) || isset($headers['authorization'])
]);
