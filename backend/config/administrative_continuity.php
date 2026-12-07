<?php

return [
    'alert_days' => explode(',', env('ADMIN_APPROVAL_ALERT_DAYS', '30,15,7,1')),
];
