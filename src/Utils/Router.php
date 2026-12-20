<?php
/**
 * Router
 * A simple, custom class for mapping URLs to Controllers
 */

class Router {
    private $routes = [];
    private $middleware = [];
    private $params = [];
    
    /**
     * Register a GET route
     */
    public function get($path, $handler, $middleware = []) {
        $this->addRoute('GET', $path, $handler, $middleware);
    }
    
    /**
     * Register a POST route
     */
    public function post($path, $handler, $middleware = []) {
        $this->addRoute('POST', $path, $handler, $middleware);
    }
    
    /**
     * Register a route for any method
     */
    public function any($path, $handler, $middleware = []) {
        $this->addRoute(['GET', 'POST'], $path, $handler, $middleware);
    }
    
    /**
     * Add route to the collection
     */
    private function addRoute($methods, $path, $handler, $middleware) {
        if (!is_array($methods)) {
            $methods = [$methods];
        }
        
        foreach ($methods as $method) {
            $this->routes[] = [
                'method' => $method,
                'path' => $path,
                'handler' => $handler,
                'middleware' => $middleware
            ];
        }
    }
    
    /**
     * Dispatch the request to the appropriate handler
     */
    public function dispatch($method, $uri) {
        // Remove query string from URI
        $uri = strtok($uri, '?');
        
        foreach ($this->routes as $route) {
            if ($route['method'] === $method || $route['method'] === '*') {
                if ($this->matchPath($route['path'], $uri)) {
                    // Run middleware first
                    foreach ($route['middleware'] as $middlewareClass) {
                        if (class_exists($middlewareClass)) {
                            $middleware = new $middlewareClass();
                            $middleware->handle();
                        }
                    }
                    
                    // Call the handler
                    return $this->callHandler($route['handler']);
                }
            }
        }
        
        // No route found
        http_response_code(404);
        echo json_encode(['error' => 'Route not found']);
        exit;
    }
    
    /**
     * Check if the request path matches the route path
     */
    private function matchPath($routePath, $requestPath) {
        // Convert route path to regex
        $pattern = preg_replace('/\{([^}]+)\}/', '([^/]+)', $routePath);
        $pattern = '#^' . $pattern . '$#';
        
        if (preg_match($pattern, $requestPath, $matches)) {
            // Store parameters for later use
            $this->params = array_slice($matches, 1);
            return true;
        }
        
        return false;
    }
    
    /**
     * Call the handler
     */
    private function callHandler($handler) {
        if (is_string($handler)) {
            // Handle "Controller@method" format
            if (strpos($handler, '@') !== false) {
                list($controller, $method) = explode('@', $handler);
                if (class_exists($controller)) {
                    $instance = new $controller();
                    if (method_exists($instance, $method)) {
                        return $instance->$method();
                    }
                }
            }
        } elseif (is_callable($handler)) {
            return call_user_func_array($handler, $this->params);
        }
        
        throw new Exception("Invalid handler: $handler");
    }
    
    /**
     * Get current request method
     */
    public static function getMethod() {
        return $_SERVER['REQUEST_METHOD'] ?? 'GET';
    }
    
    /**
     * Get current request URI
     */
    public static function getUri() {
        return $_SERVER['REQUEST_URI'] ?? '/';
    }
}
