-- 0y Pass 2: strip stale SIGNAL help (binary YES/NO only; pbx3cagi has no SIGNAL).
UPDATE tt_help_core SET displayname='Play tone on Busy', htext='If set to YES the PBX will come off-hook and play a busy tone. If set to NO the PBX will stay on-hook and play a busy message.' WHERE pkey='play_busy';
UPDATE tt_help_core SET displayname='Play tone on Congested', htext='If set to YES the PBX will come off-hook and play a congestion tone. If set to NO the PBX will stay on-hook and play a congestion message.' WHERE pkey='play_congested';
