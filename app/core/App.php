<?php
class App {
    protected $controller = 'Home';
    protected $method = 'index';
    protected $params = [];

    public function __construct() {
        $url = $this->parseURL();
        $notFound = false;

        if (isset($url[0]) && $url[0] !== '') {
            $file = __DIR__ . '/../controllers/' . ucfirst($url[0]) . '.php';
            if (preg_match('/^\w+$/', $url[0]) && file_exists($file)) {
                $this->controller = ucfirst($url[0]);
                unset($url[0]);
            } else {
                $notFound = true;
            }
        }

        require_once __DIR__ . '/../controllers/' . $this->controller . '.php';
        $this->controller = new $this->controller;

        if (isset($url[1])) {
            if (is_callable([$this->controller, $url[1]])) {
                $this->method = $url[1];
                unset($url[1]);
            } else {
                $notFound = true;
            }
        }

        if ($notFound) {
            require_once __DIR__ . '/../controllers/Home.php';
            $this->controller = new Home;
            $this->method = 'notFound';
            $url = [];
        }

        $this->params = $url ? array_values($url) : [];

        call_user_func_array([$this->controller, $this->method], $this->params);
    }

    public function parseURL() {
        if (isset($_GET['url'])) {
            $url = rtrim($_GET['url'], '/');
            $url = filter_var($url, FILTER_SANITIZE_URL);
            $url = explode('/', $url);
            return $url;
        }
    }
}
