<?php
/**
 * Base Controller
 * Base class for rendering templates and common functionality
 */

class BaseController {
    protected function render($template, $data = []) {
        // Extract data for template use
        extract($data);
        
        // Include template file
        $templatePath = __DIR__ . '/../templates/' . $template . '.php';
        if (file_exists($templatePath)) {
            include $templatePath;
        } else {
            throw new Exception("Template not found: $template");
        }
    }
    
    protected function respond($data, $code = 200) {
        http_response_code($code);
        header('Content-Type: application/json');
        echo json_encode($data);
        exit;
    }
    
    protected function fail($msg, $code = 400) {
        $this->respond(['error' => $msg], $code);
    }
}
