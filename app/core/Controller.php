<?php
class Controller {
    public function view($view, $data = []) {
        extract($data, EXTR_SKIP);   // $data['meja'] juga bisa dipakai sebagai $meja di view
        require_once __DIR__ . '/../views/' . $view . '.php';
    }

    public function model($model) {
        require_once __DIR__ . '/../models/' . $model . '.php';
        return new $model;
    }

    /** Balas JSON lalu berhenti. */
    protected function json(array $body, int $code = 200): never {
        http_response_code($code);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        echo json_encode($body, JSON_UNESCAPED_UNICODE);
        exit;
    }

    /** Endpoint JSON yang mengubah data: wajib POST + header X-CSRF-Token. Mengembalikan isi JSON yang dikirim. */
    protected function postJson(): array {
        if (!is_post()) {
            $this->json(['ok' => false, 'error' => 'Metode tidak diizinkan'], 405);
        }
        if (!csrf_ok($_SERVER['HTTP_X_CSRF_TOKEN'] ?? null)) {
            $this->json(['ok' => false, 'error' => 'Token tidak valid, muat ulang halaman'], 403);
        }
        return json_decode((string) file_get_contents('php://input'), true) ?: [];
    }
}
