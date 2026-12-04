<?php
/**
 * @package     Cybersalt.Plugin.System.CsLoginRegistrationRedirects
 * @copyright   Copyright (C) 2026 Cybersalt. All rights reserved.
 * @license     GNU General Public License version 2 or later
 */

defined('_JEXEC') or die;

use Cybersalt\Plugin\System\CsLoginRegistrationRedirects\Extension\CsLoginRegistrationRedirects;
use Joomla\CMS\Extension\PluginInterface;
use Joomla\CMS\Factory;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\Database\DatabaseInterface;
use Joomla\DI\Container;
use Joomla\DI\ServiceProviderInterface;
use Joomla\Event\DispatcherInterface;

return new class () implements ServiceProviderInterface {
    public function register(Container $container): void
    {
        $container->set(
            PluginInterface::class,
            function (Container $container) {
                $plugin = new CsLoginRegistrationRedirects(
                    $container->get(DispatcherInterface::class),
                    (array) PluginHelper::getPlugin('system', 'csloginregistrationredirects')
                );
                $plugin->setApplication(Factory::getApplication());
                $plugin->setDatabase($container->get(DatabaseInterface::class));

                return $plugin;
            }
        );
    }
};
