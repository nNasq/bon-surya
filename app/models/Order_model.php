<?php
class Order_model {
    /** Metode pembayaran yang tersedia di halaman checkout. */
    public function getPaymentMethods() {
        return [
            ['value' => 'qris', 'label' => '📲 QRIS (GoPay, OVO, ShopeePay, BCA)'],
            ['value' => 'cash', 'label' => '💵 Bayar Kasir (Tunai)']
        ];
    }

    /** Tahapan progres pesanan. state: done | current | pending */
    public function getProgressSteps() {
        return [
            ['icon' => '✅', 'label' => 'Pesanan Diterima Dapur', 'state' => 'done'],
            ['icon' => '🔥', 'label' => 'Sedang Dimasak & Disiapkan', 'state' => 'current'],
            ['icon' => '⏳', 'label' => 'Siap Diantar ke Meja ' . TABLE_NUMBER, 'state' => 'pending']
        ];
    }

    public function getEstimate() {
        return '8 - 12 Menit';
    }
}
