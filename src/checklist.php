<?php
function checklist_period(string $frequency, ?int $now=null): int {
    if ($frequency==='none') return 0;
    $now ??= time();
    if ($frequency==='weekly') return weekly_reset_enabled()?weekly_reset_moment($now):0;
    $d=(new DateTimeImmutable('@'.$now))->setTimezone(new DateTimeZone(cfg('timezone')));
    [$h,$m]=array_map('intval',explode(':',kv_get('checklist_daily_time','10:00')));
    $due=$d->setTime($h,$m);
    return ($due->getTimestamp()>$now?$due->modify('-1 day')->setTime($h,$m):$due)->getTimestamp();
}

function checklist_next(string $frequency): ?int {
    if ($frequency==='none') return null;
    if ($frequency==='weekly') return weekly_reset_enabled()?weekly_reset_next():null;
    $last=(new DateTimeImmutable('@'.checklist_period('daily')))->setTimezone(new DateTimeZone(cfg('timezone')));
    [$h,$m]=array_map('intval',explode(':',kv_get('checklist_daily_time','10:00')));
    return $last->modify('+1 day')->setTime($h,$m)->getTimestamp();
}
function personal_checklist_rows(int $member, int $character): array {
    $rows=q('SELECT * FROM personal_checklist_tasks WHERE member_id=? AND character_id=? ORDER BY id',[$member,$character])->fetchAll();
    foreach($rows as &$row) {
        $row['period']=checklist_period($row['frequency']);
        $row['done']=$row['done_period']!==null && (int)$row['done_period']===$row['period'];
    }
    return $rows;
}
