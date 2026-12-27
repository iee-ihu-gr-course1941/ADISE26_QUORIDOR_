<?php
session_start();
require_once __DIR__ . '/lib/config.php';
error_reporting(E_ALL);
ini_set('display_errors', 0);

if (isset($_GET['error']) && isset($_GET['state']) && $_GET['state'] == session_id()) {
    echo 'You denied to login.';
    exit;
}

if (isset($_GET['code']) && isset($_GET['state']) && $_GET['state'] == session_id()) {

    $tokenurl = 'https://login.iee.ihu.gr/token';
    $infourl  = 'https://api.iee.ihu.gr/profile';

    $data = 'client_id=' . urlencode($client_id)
          . '&client_secret=' . urlencode($client_secret)
          . '&grant_type=authorization_code&code=' . urlencode($_GET['code']);

    // 1) code -> access_token
    $getToken = curl_init($tokenurl);
    curl_setopt($getToken, CURLOPT_CUSTOMREQUEST, 'POST');
    curl_setopt($getToken, CURLOPT_POSTFIELDS, $data);
    curl_setopt($getToken, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($getToken, CURLOPT_HTTPHEADER, array(
        'Accept: application/json',
        'Content-Type: application/x-www-form-urlencoded'
    ));

    $server_output = curl_exec($getToken);
    if ($server_output === false) {
        echo 'Connection error: ' . htmlspecialchars(curl_error($getToken));
        exit;
    }
    $res = json_decode($server_output);

    if (isset($res->error)) {
        echo 'Token error: ' . htmlspecialchars($res->error->message);
        exit;
    }

    // 2) access_token -> στοιχεία χρήστη (token σε header)
    $getUserInfo = curl_init($infourl);
    curl_setopt($getUserInfo, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($getUserInfo, CURLOPT_HTTPHEADER, array(
        'x-access-token: ' . $res->access_token,
        'Content-Type: application/json'
    ));

    $info_output = curl_exec($getUserInfo);
    $user = json_decode($info_output);

    if (isset($user->id)) {
        $_SESSION['auth']   = true;
        $_SESSION['userID'] = $user->id;
        $_SESSION['cn']     = isset($user->cn) ? $user->cn : '';
        $_SESSION['title']  = isset($user->title) ? $user->title : '';
    }
}

if (empty($_SESSION['auth'])) {
    echo 'Login failed';
    exit;
}

header('Location: pages/menu.html');
exit;