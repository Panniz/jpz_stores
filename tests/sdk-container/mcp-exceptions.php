<?php
// Eccezioni di mcp/sdk usate da Container.php. Le interfacce PSR arrivano da PrestaShop.
namespace Mcp\Exception;

class ContainerException extends \Exception implements \Psr\Container\ContainerExceptionInterface {}
class ServiceNotFoundException extends \Exception implements \Psr\Container\NotFoundExceptionInterface {}
