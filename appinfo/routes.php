<?php

declare(strict_types=1);

return ['routes' => [
	['name' => 'page#index', 'url' => '/', 'verb' => 'GET'],
	['name' => 'place#search', 'url' => '/places', 'verb' => 'GET'],
	['name' => 'place#save', 'url' => '/settings', 'verb' => 'PUT'],
	['name' => 'admin#connect', 'url' => '/admin/connection', 'verb' => 'PUT'],
	['name' => 'admin#find', 'url' => '/admin/find', 'verb' => 'POST'],
	['name' => 'admin#install', 'url' => '/admin/install', 'verb' => 'POST'],
	['name' => 'admin#place', 'url' => '/admin/place', 'verb' => 'PUT'],
	['name' => 'admin#sync', 'url' => '/admin/sync', 'verb' => 'PUT'],
]];
