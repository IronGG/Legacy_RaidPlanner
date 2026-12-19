<?php
declare(strict_types=1);

require_once __DIR__ . '/daeva_media.php';
require_once __DIR__ . '/bot_compo_fonts.php';

function bot_daeva_image(array $character, array $data, array $variant): ?string
{
    $fonts = bot_compo_fonts();
    if (!$fonts || !function_exists('imagecreatetruecolor') || !function_exists('imagettftext')) return null;
    $view = $variant['view'];
    $groups = bot_daeva_groups($data, $view);
    $board = $view === 'daevanion' ? ($data['boards'][$variant['board']]['nodeList'] ?? []) : [];
    if (!$groups && !$board) return null;
    $dir = daeva_media_dir();
    $name = (string) $character['character_name'];
    $class = (string) ($character['classe'] ?? $data['info']['profile']['className'] ?? '');
    $icons = [];
    foreach ($groups as $items) foreach ($items as $item) $icons[] = (string) ($item['icon'] ?? '');
    foreach ($board as $node) if (($node['type'] ?? '') !== 'None') $icons[] = daeva_node_icon($node, $class);
    $available = array_filter(array_unique($icons), static fn(string $url): bool => ($path = daeva_icon_path($url, $dir)) && is_file($path));
    $fingerprint = hash('sha256', serialize([filemtime(__FILE__), $name, $class, $variant, $groups, $board, $available]));
    $path = $dir . '/card-' . hash('sha256', (string) ($character['aion_char_id'] ?? $name)) . '-' . $fingerprint . '.png';
    if (is_file($path)) return $path;
    $lockPath = $dir . '/render-' . substr($fingerprint, 0, 2) . '.lock';
    $lock = fopen($lockPath, 'c');
    if (!$lock) return null;
    try {
        if (!flock($lock, LOCK_EX | LOCK_NB)) return null;
        clearstatcache(true, $path);
        if (is_file($path)) return $path;
        $isSkills = in_array($view, ['skills', 'stigmas'], true);
        $rows = 0;
        foreach ($groups as $items) $rows += 1 + (int) ceil(count($items) / ($isSkills ? 4 : 2));
        $height = $board ? 970 : 145 + min(30, $rows) * 55;
        $image = imagecreatetruecolor(1030, $height);
        if (!$image) return null;
        try {
            $color = static fn(int $hex): int => imagecolorallocate($image, ($hex >> 16) & 255, ($hex >> 8) & 255, $hex & 255);
            $gold = $color(0xE9CA88); $muted = $color(0xBEB0CE); $white = $color(0xF5EFFF);
            $panel = $color(0x241933); $border = $color(0x594271);
            imagefill($image, 0, 0, $color(0x151020));
            imagerectangle($image, 1, 1, 1028, $height - 2, $gold);
            imagefilledrectangle($image, 2, 2, 1027, 111, $color(0x2F1D43));
            imagefilledrectangle($image, 2, 111, 1027, 114, $gold);
            $text = static function (string $text, int $x, int $y, int $size, int $color, int $width, bool $bold = false) use ($image, $fonts): void {
                $font = $fonts[$bold ? 1 : 0];
                $string = $text;
                while ($string !== '') {
                    $box = imagettfbbox($size, 0, $font, $text);
                    if ($box && $box[2] - $box[0] <= $width) break;
                    $string = mb_substr($string, 0, -1);
                    $text = $string . '…';
                }
                imagettftext($image, $size, 0, $x, $y, $color, $font, $text);
            };
            $icon = static function (string $url, int $x, int $y, int $size, bool $dim = false) use ($dir, $image): void {
                $local = daeva_icon_path($url, $dir);
                if (!$local || !is_readable($local)) return;
                $source = @imagecreatefromstring((string) file_get_contents($local));
                if (!$source) return;
                if ($dim) {
                    imagefilter($source, IMG_FILTER_GRAYSCALE);
                    imagefilter($source, IMG_FILTER_BRIGHTNESS, -65);
                }
                imagecopyresampled($image, $source, $x, $y, 0, 0, $size, $size, imagesx($source), imagesy($source));
                imagedestroy($source);
            };
            $text('LÉGION LEGACY  •  ' . mb_strtoupper(bot_daeva_label($view)), 28, 38, 17, $gold, 970, true);
            $text($name . ($class === '' ? '' : '  /  ' . $class), 28, 83, 29, $white, 970, true);
            if ($board) {
                $nodes = array_values(array_filter($board, static fn(array $node): bool => ($node['type'] ?? '') !== 'None'));
                if (!$nodes) return null;
                $left = min(array_column($nodes, 'col')); $top = min(array_column($nodes, 'row'));
                $columns = max(array_column($nodes, 'col')) - $left + 1;
                $rows = max(array_column($nodes, 'row')) - $top + 1;
                $step = min(66, (int) floor(770 / max(1, $rows, $columns)));
                if ($step < 8) return null;
                $originX = intdiv(1030 - $columns * $step, 2);
                $text($variant['label'], 28, 154, 21, $gold, 970, true);
                foreach ($nodes as $node) {
                    $x = $originX + ((int) $node['col'] - $left) * $step;
                    $y = 173 + ((int) $node['row'] - $top) * $step;
                    $open = !empty($node['open']) || $node['type'] === 'Start';
                    $url = daeva_node_icon($node, $class);
                    if (!in_array($url, $available, true)) {
                        imagerectangle($image, $x + 4, $y + 4, $x + $step - 5, $y + $step - 5, $open ? $gold : $border);
                    }
                    $icon($url, $x + 1, $y + 1, $step - 2, !$open);
                }
            } else {
                $y = 135;
                foreach ($groups as $label => $items) {
                    $text($label, 27, $y + 28, 18, $gold, 970, true);
                    $y += 55;
                    $columns = $isSkills ? 4 : 2;
                    $width = $isSkills ? 244 : 488;
                    foreach ($items as $index => $item) {
                        $x = 25 + ($index % $columns) * ($width + 4);
                        $lineY = $y + intdiv($index, $columns) * 55;
                        if ($lineY + 53 >= $height) break;
                        imagefilledrectangle($image, $x, $lineY, $x + $width, $lineY + 48, $panel);
                        $tone = match ($item['grade'] ?? '') {
                            'Unique' => $gold, 'Legend' => $color(0x6FAEE0), 'Rare' => $color(0x77C27B),
                            'Epic' => $color(0xF4A366), 'Mythic' => $color(0xF38383), default => $muted,
                        };
                        imagefilledrectangle($image, $x, $lineY, $x + 2, $lineY + 48, $tone);
                        $locked = $isSkills && (empty($item['acquired']) || empty($item['skillLevel']));
                        $icon((string) ($item['icon'] ?? ''), $x + 8, $lineY + 6, 36, $locked);
                        if ($isSkills) {
                            $text((string) $item['name'], $x + 51, $lineY + 20, 11, $locked ? $muted : $white, $width - 63);
                            $status = empty($item['acquired']) ? 'Verrouillée' : 'Niv. ' . (int) $item['skillLevel'];
                            if ($view === 'stigmas' && !empty($item['acquired']) && !empty($item['equip'])) $status .= ' · Équipée';
                            $text($status, $x + 51, $lineY + 39, 10, $locked ? $muted : $gold, $width - 63);
                        } else {
                            $text($item['line'], $x + 51, $lineY + 31, 14, $white, $width - 63);
                        }
                    }
                    $y += (int) ceil(count($items) / $columns) * 55;
                }
            }
            ob_start();
            try {
                $encoded = imagepng($image) ? (string) ob_get_contents() : '';
            } finally {
                ob_end_clean();
            }
            if ($encoded === '' || !daeva_media_write($path, $encoded)) return null;
        } finally {
            imagedestroy($image);
        }
        foreach (glob($dir . '/card-*.png', GLOB_NOSORT) ?: [] as $old) {
            if ((int) @filemtime($old) < time() - 7 * 86400) @unlink($old);
        }
        return $path;
    } finally {
        fclose($lock);
    }
}
