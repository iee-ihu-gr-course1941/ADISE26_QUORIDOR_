<?php
session_start();
require_once __DIR__ . '/lib/config.php';

$url = 'https://login.iee.ihu.gr/authorization/?' . http_build_query([
    'client_id' => $client_id,
    'response_type' => 'code',
    'scope' => 'profile',
    'state'  => session_id(),
    'redirect_uri' => 'https://users.it.teithe.gr/~theokota2/quoridor/callback.php',
]);

header("Location: $url");
exit;