<?php
declare(strict_types=1);
function discord_oauth_enabled(): bool { return kv_get('discord_oauth_enabled','0') === '1'; }
function discord_oauth_uri(): string { return kv_get('discord_oauth_uri',''); }
function discord_oauth_valid_uri(string $uri): bool {
    $p=parse_url($uri);
    return is_array($p) && !isset($p['user'],$p['pass']) && !isset($p['user']) && !isset($p['pass']) && !isset($p['query']) && !isset($p['fragment']) && !empty($p['host']) && str_ends_with($p['path']??'', '/discord_oauth.php') && (($p['scheme']??'')==='https' || (($p['scheme']??'')==='http' && in_array($p['host'],['localhost','127.0.0.1','[::1]'],true)));
}
function discord_oauth_secret(): string {
    $raw=base64_decode((string)(discord_secrets()['oauth_secret_encrypted']??''),true);
    if ($raw===false || strlen($raw)<40) return '';
    $secret=sodium_crypto_aead_xchacha20poly1305_ietf_decrypt(substr($raw,24),'legacy-discord-oauth',substr($raw,0,24),discord_credential_key());
    return $secret===false?'':$secret;
}
function discord_oauth_save_secret(string $secret): void {
    $nonce=random_bytes(24);
    discord_credentials_save(['oauth_secret_encrypted'=>base64_encode($nonce.sodium_crypto_aead_xchacha20poly1305_ietf_encrypt($secret,'legacy-discord-oauth',$nonce,discord_credential_key(true)))]);
}
function discord_oauth_request(string $path, ?array $form=null, string $token=''): array {
    $ch=curl_init(DISCORD_API.$path);
    $headers=['Accept: application/json'];
    if ($form!==null) $headers[]='Content-Type: application/x-www-form-urlencoded';
    if ($token!=='') $headers[]='Authorization: Bearer '.$token;
    curl_setopt_array($ch,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_TIMEOUT=>12,CURLOPT_CONNECTTIMEOUT=>5,CURLOPT_FOLLOWLOCATION=>false,CURLOPT_HTTPHEADER=>$headers]);
    if ($form!==null) curl_setopt_array($ch,[CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>http_build_query($form)]);
    $body=curl_exec($ch); $status=(int)curl_getinfo($ch,CURLINFO_RESPONSE_CODE); curl_close($ch);
    $data=is_string($body)?json_decode($body,true):null;
    if ($status!==200 || !is_array($data)) throw new DiscordError('Échec OAuth2 Discord (HTTP '.$status.'). Vérifie la configuration.');
    return $data;
}
