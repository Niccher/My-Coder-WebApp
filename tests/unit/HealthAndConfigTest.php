<?php

declare(strict_types=1);

namespace Tests\Unit;

use CodeIgniter\Test\CIUnitTestCase;
use Config\App;
use Config\Filters;
use Config\Services;

/**
 * Baseline configuration and routing smoke tests for My Coder WebApp.
 */
final class HealthAndConfigTest extends CIUnitTestCase
{
    public function testAppConfigLoadsWithValidDefaults(): void
    {
        $config = new App();

        $this->assertNotEmpty($config->baseURL);
        $this->assertNotEmpty($config->appTimezone);
    }

    public function testSecurityFiltersAreRegistered(): void
    {
        $filters = new Filters();

        $this->assertIsArray($filters->aliases);
        $this->assertArrayHasKey('csrf', $filters->aliases);
    }

    public function testRoutesCollectionLoadsWithoutErrors(): void
    {
        $routes = Services::routes();
        $routes->loadRoutes();

        $getRoutes = $routes->getRoutes('get');
        $this->assertIsArray($getRoutes);
        $this->assertNotEmpty($getRoutes, 'Expected at least one GET route to be registered.');
    }
}
