<?php

/*
| API routes are split by domain under routes/api/. Each file holds its public
| routes, then its auth:sanctum group, then its admin group.
| Keep this order: Laravel matches routes in the order they are registered.
*/

require __DIR__.'/api/services.php';
require __DIR__.'/api/content.php';
require __DIR__.'/api/marketing.php';
require __DIR__.'/api/users.php';
require __DIR__.'/api/cards.php';
require __DIR__.'/api/billing.php';
require __DIR__.'/api/messaging.php';
require __DIR__.'/api/blog.php';
require __DIR__.'/api/organizations.php';
require __DIR__.'/api/auth.php';
require __DIR__.'/api/admin.php';
