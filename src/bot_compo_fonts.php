<?php
declare(strict_types=1);
function bot_compo_fonts(): ?array {
    $pairs=[
        ['/usr/share/fonts/truetype/dejavu/DejaVuSans.ttf','/usr/share/fonts/truetype/dejavu/DejaVuSans-Bold.ttf'],
        ['/usr/share/fonts/truetype/freefont/FreeSans.ttf','/usr/share/fonts/truetype/freefont/FreeSansBold.ttf'],
        ['/usr/share/fonts/opentype/urw-base35/NimbusSans-Regular.otf','/usr/share/fonts/opentype/urw-base35/NimbusSans-Bold.otf'],
    ];
    foreach ($pairs as $pair) {
        if (!is_file($pair[0]) || !is_readable($pair[0]) || !is_file($pair[1]) || !is_readable($pair[1])) continue;
        if (function_exists('imagettfbbox')) {
            try {
                if (@imagettfbbox(12,0,$pair[0],'Legacy')===false || @imagettfbbox(12,0,$pair[1],'Legacy')===false) continue;
            } catch (Throwable $e) { continue; }
        }
        return $pair;
    }
    return null;
}
