<?php
declare(strict_types=1);

/* Katalog menu (halaman utama pelanggan). Hanya bisa dibuka setelah scan QR meja (/scan/qr/{token}). */
class Home extends Controller {
    public function index() {
        CustomerSession::wajib();
        $menuModel = $this->model('Menu_model');
        $cartModel = $this->model('Cart_model');

        $menu = $menuModel->all();
        foreach ($menu as &$m) {
            $m['qty'] = $cartModel->qty((int) $m['id']);
        }
        unset($m);

        /* Banner promo dinamis (diatur admin di /admin/banner). Tabel belum ada -> pakai banner bawaan agar halaman tetap jalan. */
        try {
            $banners = $this->model('Banner_model')->aktifUntukCustomer();
        } catch (Throwable $ex) {
            error_log('[banner] ' . $ex->getMessage());
            $banners = Banner_model::bawaan();
        }

        $data = [
            'layout' => 'customer', 'bodyClass' => 'wide',
            'title' => 'Menu', 'css' => ['menu', 'promo'], 'js' => ['menu', 'promo'], 'active' => 'menu',
            'banners'  => $banners,
            'meja'     => meja(),
            'menu'     => $menu,
            'cart'     => $cartModel->summary(),
            'kategori' => array_merge(['Best Seller', 'Semua Menu'], $menuModel->kategori()),
        ];

        $this->view('templates/header', $data);
        $this->view('home/index', $data);
        $this->view('templates/footer', $data);
    }

    public function notFound() {
        http_response_code(404);
        $data = ['layout' => 'customer', 'bodyClass' => 'wide', 'title' => 'Tidak ditemukan', 'css' => ['menu']];

        $this->view('templates/header', $data);
        $this->view('errors/404', $data);
        $this->view('templates/footer', $data);
    }
}
