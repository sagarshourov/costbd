<?php
return ['commission_bps'=>max(0,min(10000,(int)env('MARKETPLACE_COMMISSION_BPS',0)))];
