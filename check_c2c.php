<?php foreach(\App\Models\C2CCheck::latest()->take(8)->get() as $c){ echo "#".$c->id." ".$c->status." | created:".$c->created_at." | updated:".$c->updated_at." | resolved:".$c->resolved_at.PHP_EOL; }
