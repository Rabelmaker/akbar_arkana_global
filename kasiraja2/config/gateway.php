<?php
return ['enabled'=>(bool)env('XENDIT_ENABLED',false),'secret'=>env('XENDIT_SECRET_KEY',''),'webhook_token'=>env('XENDIT_WEBHOOK_TOKEN',''),'business_id'=>env('XENDIT_BUSINESS_ID',''),'mode'=>env('XENDIT_MODE','test'),'base_url'=>'https://api.xendit.co'];
