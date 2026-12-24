<?php
return ['keys'=>json_decode(env('AFFILIATE_WEBHOOK_KEYS','{}'),true) ?: [],'publisher_rate_bps'=>(int)env('AFFILIATE_PUBLISHER_RATE_BPS',0)];
