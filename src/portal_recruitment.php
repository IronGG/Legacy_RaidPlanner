<?php
declare(strict_types=1);

function portal_recruitment_levels(): array
{
    return ['urgent' => 'Prioritaire', 'open' => 'Ouvert', 'closed' => 'Fermé'];
}

function portal_recruitment_classes(): array
{
    return array_column(aion_class_catalog(), 'value', 'id');
}

function portal_recruitment_priorities(bool $draft): array
{
    return json_decode(kv_get($draft ? 'portal_recruitment_draft' : 'portal_recruitment_published', '{}'), true) ?: [];
}

function portal_recruitment_validate(mixed $input): array
{
    if (!is_array($input)) {
        throw new InvalidArgumentException('Priorités de recrutement invalides.');
    }
    $classes = portal_recruitment_classes();
    $levels = portal_recruitment_levels();
    $priorities = [];
    foreach ($input as $id => $priority) {
        if (!isset($classes[$id]) || !is_string($priority) || ($priority !== '' && !isset($levels[$priority]))) {
            throw new InvalidArgumentException('Classe ou priorité de recrutement invalide.');
        }
        if ($priority !== '') {
            $priorities[$id] = $priority;
        }
    }
    return $priorities;
}
