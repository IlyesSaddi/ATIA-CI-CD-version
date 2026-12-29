<?php
header('Content-Type: application/json; charset=utf-8');

$headers = function_exists('getallheaders') ? getallheaders() : [];

echo json_encode([
    'HTTP_AUTHORIZATION' => isset($_SERVER['HTTP_AUTHORIZATION']),
    'REDIRECT_HTTP_AUTHORIZATION' => isset($_SERVER['REDIRECT_HTTP_AUTHORIZATION']),
    'getallheaders_authorization' =>
        isset($headers['Authorization']) ||
        isset($headers['authorization'])
]);
