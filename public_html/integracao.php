<?php
session_start(); // necessário para validar o state gravado pelo login.phpp
require_once 'tinyAuth.php';

// 1. Verifica se o Tiny mandou o 'code' na URL
if (isset($_GET['code'])) {
    $code = $_GET['code'];

    // 2. Valida o state (anti-CSRF) e descobre de qual filial é esse login
    $state = $_GET['state'] ?? '';
    [$filial, $nonce] = array_pad(explode('.', $state, 2), 2, '');

    if ($nonce === '' || !hash_equals($_SESSION['tiny_oauth_state'] ?? '', $nonce)) {
        die("State inválido. Inicie o login novamente pelo login.php.");
    }
    unset($_SESSION['tiny_oauth_state']);

    $credenciais = tinyCredenciais($filial);

    // 3. Prepara a requisição para trocar o 'code' pelos tokens
    $curl = curl_init(TINY_TOKEN_URL);
    curl_setopt_array($curl, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CUSTOMREQUEST => "POST",
        CURLOPT_HTTPHEADER => ["Content-Type: application/x-www-form-urlencoded"],
        CURLOPT_POSTFIELDS => http_build_query([
            'grant_type' => 'authorization_code',
            'client_id' => $credenciais['client_id'],
            'client_secret' => $credenciais['client_secret'],
            'redirect_uri' => TINY_REDIRECT_URI,
            'code' => $code
        ])
    ]);

    // 4. Executa e pega a resposta do Tiny
    $response = curl_exec($curl);
    curl_close($curl);

    // Converte o JSON de resposta para Array PHP
    $retorno = json_decode($response, true);

    // 5. Se o Tiny devolveu o token com sucesso, nós salvamos!
    if (isset($retorno['access_token'])) {

        // Montamos um array apenas com o que importa
        $dados_para_salvar = [
            'access_token' => $retorno['access_token'],
            'refresh_token' => $retorno['refresh_token'],
            // time() é a hora de agora. Somamos com os segundos que o token dura
            'expires_at' => time() + $retorno['expires_in']
        ];

        // Salva num arquivo por filial: tiny_tokens_SP.json / tiny_tokens_SC.json
        file_put_contents(tinyArquivoTokens($filial), json_encode($dados_para_salvar, JSON_PRETTY_PRINT));

        header('Location: ordemCompraMenu.php');
        exit;

    } else {
        echo "Erro ao gerar token. Resposta do Tiny:<br>";
        echo htmlspecialchars($response);
    }

} else {
    echo "Código de autorização não recebido do Tiny.";
}
?>
