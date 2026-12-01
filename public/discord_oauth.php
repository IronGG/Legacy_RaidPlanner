<?php
require __DIR__.'/../src/bootstrap.php';
require_once __DIR__.'/../src/discord_oauth.php';
$me=require_login();
header('Referrer-Policy: no-referrer');
try {
    if (is_post() && ($_POST['action']??'')==='unlink') {
        unset($_SESSION['discord_oauth']);
        discord_set_link($me,'',$me);
        bot_log('oauth_unlink',0,'Compte Discord dissocié',$me['pseudo'],'success','oauth');
        flash('ok','Compte Discord dissocié.'); redirect('account_settings.php');
    }
    if (!discord_oauth_enabled()) throw new DiscordError('La liaison Discord est désactivée.');
    $uri=discord_oauth_uri(); $app=(string)dcfg('application_id'); $secret=discord_oauth_secret();
    if (!discord_oauth_valid_uri($uri) || $secret==='' || !preg_match('/^\d{17,20}$/D',$app)) throw new DiscordError('Configuration OAuth2 incomplète.');
    if (is_post() && ($_POST['action']??'')==='start') {
        $state=bin2hex(random_bytes(32));
        $_SESSION['discord_oauth']=['state'=>$state,'member'=>(int)$me['id'],'expires'=>time()+600,'uri'=>$uri,'app'=>$app];
        redirect('https://discord.com/oauth2/authorize?'.http_build_query(['client_id'=>$app,'redirect_uri'=>$uri,'response_type'=>'code','scope'=>'identify','state'=>$state,'prompt'=>'consent']));
    }
    $pending=$_SESSION['discord_oauth']??null; unset($_SESSION['discord_oauth']);
    if (is_post() || !is_array($pending) || $pending['member']!==(int)$me['id'] || $pending['expires']<time() || $pending['uri']!==$uri || $pending['app']!==$app || !is_string($_GET['state']??null) || !hash_equals($pending['state'],$_GET['state'])) throw new DiscordError('Demande de liaison expirée ou invalide. Recommence depuis ton profil.');
    if (isset($_GET['error'])) throw new DiscordError('Autorisation Discord annulée.');
    $code=$_GET['code']??null;
    if (!is_string($code) || $code==='' || strlen($code)>2048) throw new DiscordError('Code Discord invalide.');
    $token=discord_oauth_request('/oauth2/token',['client_id'=>$app,'client_secret'=>$secret,'grant_type'=>'authorization_code','code'=>$code,'redirect_uri'=>$uri]);
    if (!is_string($token['access_token']??null) || $token['access_token']==='') throw new DiscordError('Jeton OAuth2 absent.');
    $user=discord_oauth_request('/users/@me',null,$token['access_token']);
    $did=$user['id']??null;
    if (!is_string($did) || !preg_match('/^\d{17,20}$/D',$did)) throw new DiscordError('Identité Discord invalide.');
    tx(function() use($me,$did,$user){
        if (q('SELECT 1 FROM members WHERE discord_id=? AND id<>?',[$did,$me['id']])->fetchColumn()) throw new DiscordError('Ce compte Discord est déjà associé à un autre compte Legacy.');
        q('UPDATE members SET discord_id=?, discord_name=?, updated_at=? WHERE id=?',[$did,mb_substr((string)($user['global_name']??$user['username']??''),0,100),time(),$me['id']]);
    });
    bot_log('oauth_link',0,'Compte Discord vérifié et associé',$me['pseudo'],'success','oauth');
    flash('ok','Compte Discord associé avec succès.');
} catch (UserError $e) { flash('error',$e->getMessage()); }
catch (Throwable $e) { flash('error','Erreur technique lors de la liaison Discord.'); }
redirect('account_settings.php');
