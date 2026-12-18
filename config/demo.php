<?php
return ['enabled'=>(bool)env('JW_DEMO_ENABLED',false),'password'=>env('JW_DEMO_PASSWORD'),'roles'=>json_decode(file_get_contents(__DIR__.'/demo-roles.json'),true,512,JSON_THROW_ON_ERROR)];
