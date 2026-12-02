<?php
// Arquivo: tinyAuth.php

const TINY_TOKEN_URL = "https://accounts.tiny.com.br/realms/tiny/protocol/openid-connect/token";
const TINY_REDIRECT_URI = "https://grupocavalcante.net.br/integracao.php";

// Descobre a filial (SP/SC) a partir do usuário logado (GP@SP / GP@SC)
function tinyFilialAtual() {
    if (session_status() === PHP_SESSION_NONE) session_start();

    $mapa = ['GP@SP' => 'SP', 'GP@SC' => 'SC'];
    $usuario = $_SESSION['UsuarioNome'] ?? '';

    if (!isset($mapa[$usuario])) {
        die("Não foi possível identificar a filial do usuário logado. Faça login novamente.");
    }
    return $mapa[$usuario];
}

function tinyCredenciais($filial) {
    $arquivoConfig = __DIR__ . '/tiny_config.php';
    if (!file_exists($arquivoConfig)) {
        die("Arquivo tiny_config.php não encontrado no servidor. Ele não vai pelo git: envie-o manualmente.");
    }
    $config = require $arquivoConfig;

    if (!isset($config[$filial])) {
        die("Filial desconhecida: " . htmlspecialchars($filial));
    }
    return $config[$filial];
}

function tinyArquivoTokens($filial) {
    return __DIR__ . '/tiny_tokens_' . $filial . '.json';
}

function obterTokenValidoTiny($filial = null) {
    $filial = $filial ?? tinyFilialAtual();
    $credenciais = tinyCredenciais($filial);
    $arquivoTokens = tinyArquivoTokens($filial);

    if (!file_exists($arquivoTokens)) {
        die("Tokens da filial $filial não encontrados. Você precisa rodar o login.php para fazer a autorização inicial.");
    }

    $dados = json_decode(file_get_contents($arquivoTokens), true);

    // Verifica se o token ainda é válido (com margem de 5 minutos / 300 segundos)
    if (time() < ($dados['expires_at'] - 300)) {
        return $dados['access_token'];
    }

    // Se chegou aqui, o access_token expirou. Vamos usar o refresh_token!
    $curl = curl_init(TINY_TOKEN_URL);
    curl_setopt_array($curl, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CUSTOMREQUEST => "POST",
        CURLOPT_HTTPHEADER => ["Content-Type: application/x-www-form-urlencoded"],
        CURLOPT_POSTFIELDS => http_build_query([
            'grant_type' => 'refresh_token',
            'client_id' => $credenciais['client_id'],
            'client_secret' => $credenciais['client_secret'],
            'refresh_token' => $dados['refresh_token']
        ])
    ]);

    $response = curl_exec($curl);
    $err = curl_error($curl);
    curl_close($curl);

    if ($err) {
        die("Erro cURL ao renovar token: " . $err);
    }

    $novoRetorno = json_decode($response, true);

    // Se a renovação deu certo, salva os novos dados
    if (isset($novoRetorno['access_token'])) {
        $dados['access_token'] = $novoRetorno['access_token'];

        if (isset($novoRetorno['refresh_token'])) {
            $dados['refresh_token'] = $novoRetorno['refresh_token'];
        }

        $dados['expires_at'] = time() + $novoRetorno['expires_in'];

        // Sobrescreve o arquivo com os tokens novos
        file_put_contents($arquivoTokens, json_encode($dados, JSON_PRETTY_PRINT));

        return $dados['access_token'];
    } else {
        die("Falha ao renovar o token da filial $filial. O Refresh Token pode ter expirado (passou mais de 24h). Faça login novamente. Resposta: " . $response);
    }
}
?>
