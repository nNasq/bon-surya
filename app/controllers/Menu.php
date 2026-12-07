<?php
declare(strict_types=1);

class Menu extends Controller {
    public function __construct() {
        CustomerSession::wajib();
    }

    /* Alamat lama /menu -> katalog ada di Home */
    public function index() {
        redirect('home');
    }

    /* /menu/detail/{id}?line=L1&from=cart  (line = ubah racikan, from = tombol kembali) */
    public function detail($id = 0) {
        $id       = (int) $id;
        $meja     = meja();
        $menuModel = $this->model('Menu_model');
        $cartModel = $this->model('Cart_model');

        $m = $menuModel->find($id);
        if ($m === null) {
            redirect('home');
        }
        $o = $menuModel->options($id);

        $lid  = (string) ($_GET['line'] ?? '');
        $edit = $lid !== '' ? $cartModel->line($lid) : null;
        if ($lid !== '' && ($edit === null || (int) $edit['mid'] !== $id)) {
            redirect('cart');
        }
        $backs = [
            'menu'     => [url('home'), 'Kembali ke Menu'],
            'cart'     => [url('cart'), 'Kembali ke Keranjang'],
            'checkout' => [url('checkout'), 'Kembali ke Checkout'],
        ];
        $from = (string) ($_GET['from'] ?? '');
        if (!isset($backs[$from])) {
            $from = $edit ? 'cart' : 'menu';
        }
        [$backUrl, $backLabel] = $backs[$from];

        $data = [
            'layout' => 'customer', 'bodyClass' => 'wide cols',
            'title' => 'Detail Menu', 'css' => ['detail'], 'js' => ['detail'],
            'meja' => $meja, 'id' => $id, 'm' => $m, 'o' => $o, 'lid' => $lid, 'edit' => $edit,
            'backUrl' => $backUrl, 'backLabel' => $backLabel,
            'saved' => $edit ?? ['r' => 0, 'a' => [], 'note' => ''],
            'no' => $edit ? (int) $edit['no'] : $cartModel->qty($id) + 1,
            'topTitle' => 'Detail Menu', 'topBack' => $backUrl,
        ];

        $this->view('templates/header', $data);
        $this->view('menu/detail', $data);
        $this->view('templates/footer', $data);
    }
}
