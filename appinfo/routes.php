<?php

declare(strict_types=1);

return ['routes' => [
	['name' => 'page#index', 'url' => '/', 'verb' => 'GET'],
	['name' => 'place#search', 'url' => '/places', 'verb' => 'GET'],
	['name' => 'place#save', 'url' => '/settings', 'verb' => 'PUT'],
	['name' => 'quran#index', 'url' => '/quran', 'verb' => 'GET'],
	['name' => 'quran#choose', 'url' => '/quran/recitations', 'verb' => 'PUT'],
	['name' => 'quran#players', 'url' => '/quran/players', 'verb' => 'PUT'],
	['name' => 'quran#download', 'url' => '/quran/download', 'verb' => 'POST'],
	['name' => 'quran#createKey', 'url' => '/quran/keys', 'verb' => 'POST'],
	['name' => 'quran#deleteKey', 'url' => '/quran/keys/{id}', 'verb' => 'DELETE'],
	['name' => 'quran#listen', 'url' => '/quran/listen/{recitation}', 'verb' => 'GET'],
	['name' => 'subsonic#ask', 'url' => '/rest/{question}', 'verb' => 'GET', 'requirements' => ['question' => '[A-Za-z0-9]+(\.view)?']],
	['name' => 'subsonic#askByForm', 'url' => '/rest/{question}', 'verb' => 'POST', 'requirements' => ['question' => '[A-Za-z0-9]+(\.view)?']],
	['name' => 'admin#space', 'url' => '/admin/space', 'verb' => 'PUT'],
	['name' => 'admin#clear', 'url' => '/admin/recordings', 'verb' => 'DELETE'],
	['name' => 'admin#connect', 'url' => '/admin/connection', 'verb' => 'PUT'],
	['name' => 'admin#find', 'url' => '/admin/find', 'verb' => 'POST'],
	['name' => 'admin#install', 'url' => '/admin/install', 'verb' => 'POST'],
	['name' => 'admin#look', 'url' => '/admin/look', 'verb' => 'POST'],
	['name' => 'admin#update', 'url' => '/admin/update', 'verb' => 'POST'],
	['name' => 'admin#place', 'url' => '/admin/place', 'verb' => 'PUT'],
	['name' => 'admin#sync', 'url' => '/admin/sync', 'verb' => 'PUT'],
]];
