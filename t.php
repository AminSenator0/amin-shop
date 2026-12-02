<?php $v = \App\Models\StoreSetting::where('key','rules_content')->value('value'); echo bin2hex($v).PHP_EOL;
