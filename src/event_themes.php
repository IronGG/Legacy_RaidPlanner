<?php
declare(strict_types=1);

function event_themes(): array
{
    return [
        'christmas' => [
            'label' => 'Noël',
            'stylesheet' => 'assets/themes/noel/decorations.css',
            'decorations' => [
                'snow' => 'Neige plein écran',
                'garland' => 'Guirlande du menu',
                'pine' => 'Sapin et boules de la bannière',
                'ice' => 'Neige accumulée et glaçons',
                'hat' => 'Bonnet du logo',
                'gifts' => 'Cadeaux',
                'lantern' => 'Lanterne',
            ],
        ],
    ];
}

function event_theme_settings(): array
{
    $saved = json_decode(kv_get('event_theme'), true);
    if (is_array($saved) && isset(event_themes()[$saved['theme'] ?? ''])) {
        return $saved;
    }
    return [
        'theme' => 'christmas',
        'enabled' => kv_get('site_ambience') === 'christmas',
        'decorations' => array_keys(event_themes()['christmas']['decorations']),
        'intensity' => 'normal',
        'motion' => true,
        'start' => '',
        'end' => '',
    ];
}

function event_theme_is_active(array $settings): bool
{
    $today = date('Y-m-d');
    return $settings['enabled']
        && ($settings['start'] === '' || $today >= $settings['start'])
        && ($settings['end'] === '' || $today <= $settings['end']);
}

function event_theme_valid_date(string $value): bool
{
    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
    return $value === '' || ($date !== false && $date->format('Y-m-d') === $value);
}

function event_theme_save(array $input): void
{
    $theme = $input['theme'] ?? '';
    $themes = event_themes();
    $intensity = $input['intensity'] ?? '';
    $decorations = $input['decorations'] ?? [];
    $start = $input['start'] ?? '';
    $end = $input['end'] ?? '';
    if (!is_string($theme) || !isset($themes[$theme])
        || !in_array($intensity, ['light', 'normal', 'strong'], true)
        || !is_array($decorations)
        || !is_string($start) || !is_string($end)
        || !event_theme_valid_date($start) || !event_theme_valid_date($end)
        || ($start !== '' && $end !== '' && $start > $end)) {
        throw new InvalidArgumentException('Vérifie le thème, l’intensité et les dates.');
    }
    $settings = [
        'theme' => $theme,
        'enabled' => ($input['enabled'] ?? '') === '1',
        'decorations' => array_values(array_filter(
            array_keys($themes[$theme]['decorations']),
            static fn(string $key): bool => in_array($key, $decorations, true)
        )),
        'intensity' => $intensity,
        'motion' => ($input['motion'] ?? '') === '1',
        'start' => $start,
        'end' => $end,
    ];
    kv_set('event_theme', json_encode($settings, JSON_THROW_ON_ERROR));
}
