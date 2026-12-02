<?php
require_once 'tinyAuth.php';

// A filial vem do usuário logado (GP@SP / GP@SC)
$filial = tinyFilialAtual();
$credenciais = tinyCredenciais($filial);

// state anti-CSRF: guarda um valor aleatório na sessão e a filial junto
$_SESSION['tiny_oauth_state'] = bin2hex(random_bytes(16));
$state = $filial . '.' . $_SESSION['tiny_oauth_state'];

// URL de autorização oficial da API Tiny 3.0 (OpenID Connect)
$auth_url = "https://accounts.tiny.com.br/realms/tiny/protocol/openid-connect/auth?" . http_build_query([
    "client_id" => $credenciais['client_id'],
    "redirect_uri" => TINY_REDIRECT_URI,
    "response_type" => "code",
    "scope" => "openid", // necessário para usar a API
    "state" => $state
]);
header("Location: $auth_url");
exit;
?>
