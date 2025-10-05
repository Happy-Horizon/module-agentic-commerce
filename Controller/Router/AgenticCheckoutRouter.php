<?php
namespace MaxMage\AgenticCommerce\Controller\Router;

use Magento\Framework\App\RouterInterface;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\App\ActionFactory;
use Magento\Framework\App\ActionInterface;

class AgenticCheckoutRouter implements RouterInterface
{
    /**
     * Route patterns and constants
     */
    private const BASE_PATH = 'checkout_sessions';
    private const SESSION_ID_PATTERN = '(\w+)';

    /**
     * Route patterns for matching
     */
    private const ROUTES = [
        'create_session' => [
            'pattern' => '^' . self::BASE_PATH . '$',
            'method' => 'POST',
            'controller' => 'MaxMage\AgenticCommerce\Controller\Index\Index'
        ],
        'update_session' => [
            'pattern' => '^' . self::BASE_PATH . '/' . self::SESSION_ID_PATTERN . '$',
            'method' => 'POST',
            'controller' => 'MaxMage\AgenticCommerce\Controller\Update\Index'
        ],
        'get_session' => [
            'pattern' => '^' . self::BASE_PATH . '/' . self::SESSION_ID_PATTERN . '$',
            'method' => 'GET',
            'controller' => 'MaxMage\AgenticCommerce\Controller\Retrieve\Index'
        ],
        'complete_session' => [
            'pattern' => '^' . self::BASE_PATH . '/' . self::SESSION_ID_PATTERN . '/complete$',
            'method' => 'POST',
            'controller' => 'MaxMage\AgenticCommerce\Controller\Complete\Index'
        ],
        'cancel_session' => [
            'pattern' => '^' . self::BASE_PATH . '/' . self::SESSION_ID_PATTERN . '/cancel$',
            'method' => 'POST',
            'controller' => 'MaxMage\AgenticCommerce\Controller\Cancel\Index'
        ]
    ];

    /**
     * Parameter constants
     */
    private const SESSION_ID_PARAM = 'checkout_session_id';

    public function __construct(
        protected ActionFactory $actionFactory
    ) {}

    public function match(RequestInterface $request): ?ActionInterface
    {
        $path = $this->getCleanPath($request);
        $method = $request->getMethod();

        foreach (self::ROUTES as $routeName => $routeConfig) {
            if ($this->matchesRoute($path, $method, $routeConfig)) {
                return $this->createAction($request, $path, $routeConfig);
            }
        }

        return null;
    }

    /**
     * Get clean path from request
     */
    private function getCleanPath(RequestInterface $request): string
    {
        return trim($request->getPathInfo(), '/');
    }

    /**
     * Check if path and method match route configuration
     */
    private function matchesRoute(string $path, string $method, array $routeConfig): bool
    {
        return $method === $routeConfig['method'] &&
               preg_match('#' . $routeConfig['pattern'] . '#', $path);
    }

    /**
     * Create action instance for matched route
     */
    private function createAction(RequestInterface $request, string $path, array $routeConfig): ActionInterface
    {
        $this->setSessionIdParam($request, $path, $routeConfig['pattern']);
        return $this->actionFactory->create($routeConfig['controller'], ['request' => $request]);
    }

    /**
     * Extract and set session ID parameter if present in route
     */
    private function setSessionIdParam(RequestInterface $request, string $path, string $pattern): void
    {
        if (preg_match('#' . $pattern . '#', $path, $matches) && isset($matches[1])) {
            $request->setParam(self::SESSION_ID_PARAM, $matches[1]);
        }
    }
}
