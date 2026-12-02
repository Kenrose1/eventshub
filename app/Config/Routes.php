<?php

use CodeIgniter\Router\RouteCollection;

/** @var RouteCollection $routes */

$routes->get('/', 'Site::home');
$routes->get('home', 'Site::home');
$routes->get('events', 'Site::events');
$routes->get('events/(:num)/info', 'Site::eventInfo/$1');
$routes->get('events/(:num)/report\.docx', 'EventReports::download/$1');
$routes->post('events/(:num)/register', 'Events::attend/$1', ['filter' => 'csrf']);
$routes->get('events/(:segment)/(:segment)', 'Site::event/$1/$2');
$routes->get('calendar', 'Site::calendar');
$routes->get('notifications', 'Notifications::index');
$routes->post('notifications/read', 'Notifications::read', ['filter' => 'csrf']);
$routes->get('workspace', 'Events::state');
$routes->get('workspace/token', 'Events::token');
$routes->get('workspace/assignees', 'Events::assignees');
$routes->get('workspace/(:num)/checker', 'Events::checker/$1');
$routes->post('workspace/(:num)/checker/lookup', 'Events::checkerLookup/$1', ['filter' => 'csrf']);
$routes->post('assistant', 'EventAssistant::ask', ['filter' => 'csrf']);
$routes->post('workspace/create', 'Events::create', ['filter' => 'csrf']);
$routes->post('workspace/(:num)/assistant', 'EventAssistant::ask/$1', ['filter' => 'csrf']);
$routes->post('workspace/(:num)/plan-check', 'EventAssistant::checkPlan/$1', ['filter' => 'csrf']);
$routes->post('workspace/(:num)/(:segment)', 'Events::change/$1/$2', ['filter' => 'csrf']);
$routes->get('admin', 'Site::adminDashboard');
$routes->post('admin/assistant', 'EventAssistant::askAdmin', ['filter' => 'csrf']);
$routes->get('admin/reviews', 'Site::adminReviews');
$routes->get('admin/reviews/queue', 'Site::adminReviewQueue');
$routes->post('admin/reviews/(:num)/summary', 'EventAssistant::reviewSummary/$1', ['filter' => 'csrf']);
$routes->get('admin/calendar', 'Site::adminCalendar');
$routes->get('admin/analytics', 'Site::adminAnalytics');
$routes->get('admin/history', 'Site::adminHistory');
$routes->post('admin/history/(:num)/purge', 'EventHistory::purge/$1', ['filter' => 'csrf']);
$routes->post('admin/reviews/(:num)', 'EventReviews::decide/$1', ['filter' => 'csrf']);
$routes->get('about-us', 'Site::about');
$routes->get('account', 'Site::account');
$routes->get('account/photo', 'Account::photo');
$routes->group('account', ['filter' => 'csrf'], static function (RouteCollection $routes): void {
    $routes->post('signup', 'Account::signup');
    $routes->post('login', 'Account::login');
    $routes->post('profile', 'Account::profile');
    $routes->post('photo', 'Account::uploadPhoto');
    $routes->post('photo/remove', 'Account::removePhoto');
    $routes->post('verify-email', 'Account::verifyEmail');
    $routes->post('resend-code', 'Account::resendCode');
    $routes->post('cancel-verification', 'Account::cancelVerification');
    $routes->post('password', 'Account::password');
    $routes->post('password-reset/request', 'Account::passwordReset/request');
    $routes->post('password-reset/resend', 'Account::passwordReset/resend');
    $routes->post('password-reset/verify', 'Account::passwordReset/verify');
    $routes->post('password-reset/complete', 'Account::passwordReset/complete');
    $routes->post('password-reset/cancel', 'Account::passwordReset/cancel');
    $routes->post('logout', 'Account::logout');
});
$routes->set404Override('App\Controllers\Site::notFound');
