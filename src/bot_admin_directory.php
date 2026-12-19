<?php
declare(strict_types=1);

function bot_admin_discord_directory(): array
{
    $directory = json_decode(kv_get('bot_discord_directory', kv_get('bot_daeva_directory')), true);
    return is_array($directory) && ($directory['guild'] ?? null) === (string) dcfg('guild_id')
        ? $directory : [];
}

function bot_admin_load_discord_directory(): string
{
    $guild = (string) dcfg('guild_id');
    if (!preg_match('/^\d{17,20}$/D', $guild) || empty(discord_secrets()['bot_token'])) {
        throw new UserError('Enregistre les identifiants du bot et le salon des Wars avant de charger les salons et les rôles.');
    }
    $retryKey = 'bot_daeva_admin_retry_load_daeva_directory';
    if ((int) ($_SESSION[$retryKey] ?? 0) > time()) {
        throw new UserError('Attends 30 secondes entre deux demandes.');
    }
    $_SESSION[$retryKey] = time() + 30;

    $channels = array_filter(discord_api('GET', '/guilds/' . $guild . '/channels'),
        static fn(array $channel): bool => in_array($channel['type'] ?? null, [0, 5], true));
    $roles = discord_api('GET', '/guilds/' . $guild . '/roles');
    kv_set('bot_discord_directory', json_encode([
        'guild' => $guild,
        'channels' => array_column($channels, 'name', 'id'),
        'roles' => array_column($roles, 'name', 'id'),
    ], JSON_THROW_ON_ERROR));
    return 'Liste des salons et rôles Discord chargée.';
}

function bot_admin_channel_field(
    string $label,
    string $name,
    string|array $selected,
    bool $required = false,
    string $emptyLabel = 'Aucun salon sélectionné',
): void {
    $multiple = is_array($selected);
    $channels = array_map(static fn(string $channel): string => '#' . $channel, bot_admin_discord_directory()['channels'] ?? []);
    if (!$channels): ?>
      <label><?= e($label) ?>
        <?php if ($multiple): ?>
          <textarea name="<?= e($name) ?>" rows="3" placeholder="Un identifiant par ligne"><?= e(implode("\n", $selected)) ?></textarea>
        <?php else: ?>
          <input name="<?= e($name) ?>" inputmode="numeric" pattern="[0-9]{17,20}" value="<?= e($selected) ?>"
                 placeholder="Identifiant Discord du salon"<?= $required ? ' required' : '' ?>>
        <?php endif; ?>
        <small><a href="?tab=config">Charger les salons dans Configuration</a></small>
      </label>
      <?php
      return;
    endif;

    foreach ((array) $selected as $id) {
        if ($id !== '') $channels[$id] ??= 'Salon enregistré · ' . $id;
    }
    natcasesort($channels);
    if (!$multiple && !$required) $channels = ['' => $emptyLabel] + $channels;
    $selectedChannels = array_intersect_key($channels, array_flip((array) $selected));
    ?>
    <details class="admin-fold bot-channel-picker" data-channel-picker>
      <summary>
        <span><?= e($label) ?></span>
        <span class="bot-channel-selection" data-channel-selection data-empty-label="<?= e($emptyLabel) ?>"><?= e($selectedChannels ? implode(', ', $selectedChannels) : $emptyLabel) ?></span>
      </summary>
      <div class="admin-fold-body bot-channel-picker-body">
        <label data-channel-search-label hidden>Rechercher un salon
          <input type="search" data-channel-search autocomplete="off">
        </label>
        <div class="bot-channel-options" role="group" aria-label="<?= e($label) ?>">
          <?php foreach ($channels as $id => $channel): ?>
            <label class="bot-channel-option">
              <input type="<?= $multiple ? 'checkbox' : 'radio' ?>" name="<?= e($name) ?><?= $multiple ? '[]' : '' ?>"
                     value="<?= e($id) ?>"<?= isset($selectedChannels[$id]) ? ' checked' : '' ?><?= $required ? ' required' : '' ?>>
              <span><?= e($channel) ?></span>
            </label>
          <?php endforeach; ?>
        </div>
        <p data-channel-empty role="status" hidden>Aucun salon trouvé.</p>
      </div>
    </details>
    <?php
}
