<?php
declare(strict_types=1);

function bot_registration_admin_action(string $action, array $input): string
{
    if ($action === 'test_registration') {
        if (empty($input['confirm'])) throw new UserError('Confirme le test dans le salon enregistré.');
        $key = 'bot_registration_last_test';
        tx(function () use ($key): void {
            if ((int)kv_get($key)>time()) throw new UserError('Patiente 30 secondes entre deux tests.');
            kv_set($key, (string)(time()+30));
        });
        bot_registration_deliver(bot_registration_settings());
        return 'Exemple fictif envoyé sans mention.';
    }
    if ($action !== 'save_registration') throw new UserError('Action inconnue.');
    $next = bot_registration_settings();
    $next['enabled'] = isset($input['enabled']);
    $next['guild'] = (string) dcfg('guild_id');
    foreach (['channel','role'] as $field) {
        $id = $input[$field] ?? '';
        if (!is_string($id) || (trim($id) !== '' && !bot_daeva_id(trim($id)))) throw new UserError('Identifiant Discord incorrect.');
        $next[$field] = trim($id);
    }
    if ($next['enabled']) {
        if (!isset($input['private'])) throw new UserError('Confirme que seuls les officiers voient le salon.');
        if (!bot_site_notification_ready('verification.php')) throw new UserError('Renseigne l’adresse HTTPS publique du site dans Configuration.');
        bot_registration_channel($next);
    }
    tx(function () use ($next): void {
        $old = bot_registration_settings();
        if (array_diff_assoc($next, $old)) {
            bot_registration_cancel();
            $next['generation'] = bin2hex(random_bytes(8));
        }
        kv_set('bot_registration_settings',json_encode($next, JSON_THROW_ON_ERROR));
    });
    return $next['enabled'] ? 'Accueil activé pour les prochaines inscriptions.' : 'Notifications d’inscription désactivées.';
}
