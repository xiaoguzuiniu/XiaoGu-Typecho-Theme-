<?php
/**
 * Typecho Blog Platform
 *
 * @copyright  Copyright (c) 2008 Typecho team (http://www.typecho.org)
 * @license    GNU General Public License 2.0
 * @version    $Id: index.php 1153 2009-07-02 10:53:22Z magike.net $
 */

$requestPath = parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH);
if (is_string($requestPath) && preg_match('#^/api/music/(tracks(?:/\\d+/audio)?|imports)/?$#', $requestPath)) {
    require __DIR__ . '/api/music.php';
    exit;
}
if (is_string($requestPath) && rtrim($requestPath, '/') === '/api/overtime') {
    require __DIR__ . '/api/overtime.php';
    exit;
}
if (is_string($requestPath) && rtrim($requestPath, '/') === '/api/package') {
    require __DIR__ . '/api/package.php';
    exit;
}
if (is_string($requestPath) && rtrim($requestPath, '/') === '/api/moments') {
    require __DIR__ . '/api/moments.php';
    exit;
}
if (is_string($requestPath) && rtrim($requestPath, '/') === '/api/gallery') {
    require __DIR__ . '/api/gallery.php';
    exit;
}
if (is_string($requestPath) && rtrim($requestPath, '/') === '/api/ledger') {
    require __DIR__ . '/api/ledger.php';
    exit;
}
if (is_string($requestPath) && rtrim($requestPath, '/') === '/api/fitness') {
    require __DIR__ . '/api/fitness.php';
    exit;
}

/** 载入配置支持 */
if (!defined('__TYPECHO_ROOT_DIR__') && !@include_once 'config.inc.php') {
    file_exists('./install.php') ? header('Location: install.php') : print('Missing Config File');
    exit;
}

/** 初始化组件 */
\Widget\Init::alloc();

/** 注册一个初始化插件 */
\Typecho\Plugin::factory('index.php')->call('begin');

/** 开始路由分发 */
\Typecho\Router::dispatch();

/** 注册一个结束插件 */
\Typecho\Plugin::factory('index.php')->call('end');
