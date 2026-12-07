<?php

use CodeIgniter\Router\RouteCollection;

/** @var RouteCollection $routes */
$routes->get('/', 'Home::index');

$routes->group('api', static function ($routes) {
    // Preflight CORS (header ditambahkan oleh CorsFilter)
    $routes->options('(:any)', 'ApiController::preflight');

    // Autentikasi
    $routes->post('register', 'ApiController::register');
    $routes->post('login', 'ApiController::login');
    $routes->post('logout', 'ApiController::logout');
    $routes->get('me', 'ApiController::me');
    $routes->post('forgot-password', 'ApiController::forgotPassword');
    $routes->post('reset-password', 'ApiController::resetPassword');

    // Katalog (publik)
    $routes->get('produk', 'ApiController::listProduk');
    $routes->get('produk/(:num)', 'ApiController::showProduk/$1');
    $routes->get('kategori', 'ApiController::getKategori');
    $routes->get('kategori/(:num)/produk', 'ApiController::getProdukByKategori/$1');
    // Alias lama (nama menyesatkan, tetap dipertahankan untuk kompatibilitas)
    $routes->get('koleksi/(:num)', 'ApiController::getProdukByKategori/$1');
    $routes->get('lokasi', 'ApiController::getLokasi');
    $routes->get('produk-lokasi/(:num)', 'ApiController::getProdukByLokasi/$1');
    $routes->get('uploads/(:any)', 'ApiController::serveImage/$1');

    // Koleksi / bookmark (wajib login, identitas dari token)
    $routes->get('koleksi', 'ApiController::getKoleksi');
    $routes->post('koleksi', 'ApiController::addKoleksi');
    $routes->post('koleksi/toggle', 'ApiController::toggleKoleksi');
    $routes->delete('koleksi/(:num)', 'ApiController::removeKoleksi/$1');

    // Penyewaan (wajib login)
    $routes->get('sewa', 'ApiController::riwayatSewa');
    $routes->post('sewa', 'ApiController::tambahSewa');
    $routes->get('sewa/(:num)', 'ApiController::detailSewa/$1');
    $routes->post('sewa/(:num)/batal', 'ApiController::batalSewa/$1');
});
