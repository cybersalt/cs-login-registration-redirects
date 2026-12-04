<?php
/**
 * @package     Cybersalt.Plugin.System.CsLoginRegistrationRedirects
 * @copyright   Copyright (C) 2026 Cybersalt. All rights reserved.
 * @license     GNU General Public License version 2 or later
 */

defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\Installer\Installer;
use Joomla\CMS\Installer\InstallerAdapter;
use Joomla\CMS\Installer\InstallerScriptInterface;
use Joomla\CMS\Language\Text;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;
use Joomla\Registry\Registry;

return new class () implements InstallerScriptInterface {

    private const ELEMENT = 'csloginregistrationredirects';

    /**
     * The two plugins this one replaces: old element => [new section prefix, old param names to carry over].
     */
    private const OLD_PLUGINS = [
        'cshikashoploginredirect' => [
            'hika',
            ['redirect_type', 'redirect_menu', 'redirect_url', 'redirect_article', 'apply_to_products', 'apply_to_categories', 'show_message', 'custom_message'],
        ],
        'csregistrationredirect' => [
            'reg',
            ['redirect_type', 'redirect_menu', 'redirect_url', 'redirect_article', 'show_message', 'custom_message'],
        ],
    ];

    /** @var string[] Old plugins taken over during this install, for the post-install card. */
    private array $replaced = [];

    public function install(InstallerAdapter $adapter): bool
    {
        return true;
    }

    public function update(InstallerAdapter $adapter): bool
    {
        return true;
    }

    public function uninstall(InstallerAdapter $adapter): bool
    {
        return true;
    }

    public function preflight(string $type, InstallerAdapter $adapter): bool
    {
        return true;
    }

    public function postflight(string $type, InstallerAdapter $adapter): bool
    {
        if ($type !== 'install' && $type !== 'update' && $type !== 'discover_install') {
            return true;
        }

        // Only on first install: an update must keep a plugin the admin switched off, off.
        if ($type !== 'update') {
            $this->enablePlugin();
        }

        // Runs on update too, so an old plugin installed alongside a later version is still taken over.
        $this->replaceOldPlugins();

        $this->showPostInstallMessage($type);

        return true;
    }

    /**
     * Auto-enable the plugin on first install so site owners don't have to
     * dig through the plugin manager to find it.
     */
    private function enablePlugin(): void
    {
        $db = Factory::getContainer()->get(DatabaseInterface::class);

        $query = $db->getQuery(true)
            ->update($db->quoteName('#__extensions'))
            ->set($db->quoteName('enabled') . ' = 1')
            ->where($db->quoteName('element') . ' = ' . $db->quote(self::ELEMENT))
            ->where($db->quoteName('folder') . ' = ' . $db->quote('system'))
            ->where($db->quoteName('type') . ' = ' . $db->quote('plugin'));

        $db->setQuery($query);
        $db->execute();
    }

    /**
     * Copy the settings (and on/off state) of the old HikaShop Login Redirect and
     * Registration Redirect plugins into this plugin's matching section, then
     * switch the old plugin off and uninstall it.
     *
     * Settings are copied once per old plugin (a `migrated_<element>` marker is
     * saved), so a later update never overwrites what the admin set here.
     */
    private function replaceOldPlugins(): void
    {
        $db  = Factory::getContainer()->get(DatabaseInterface::class);
        $own = $this->findPlugin($db, self::ELEMENT);

        if (!$own) {
            return;
        }

        $params  = new Registry($own->params);
        $changed = false;

        foreach (self::OLD_PLUGINS as $element => [$prefix, $names]) {
            $old = $this->findPlugin($db, $element);

            if (!$old) {
                continue;
            }

            if (!$params->get('migrated_' . $element)) {
                $oldParams = new Registry($old->params);

                foreach ($names as $name) {
                    if ($oldParams->exists($name)) {
                        $params->set($prefix . '_' . $name, $oldParams->get($name));
                    }
                }

                $params->set($prefix . '_enabled', (int) $old->enabled === 1 ? 1 : 0);
                $params->set('migrated_' . $element, 1);
                $changed = true;
            }

            $this->setEnabled($db, (int) $old->extension_id, 0);

            try {
                $installer = new Installer();
                $installer->setDatabase($db);
                $installer->uninstall('plugin', (int) $old->extension_id);
            } catch (\Throwable $e) {
                // It is switched off, which is what matters; the admin can uninstall it by hand.
            }

            $this->replaced[] = $element;
        }

        if ($changed) {
            $json  = $params->toString();
            $id    = (int) $own->extension_id;
            $query = $db->getQuery(true)
                ->update($db->quoteName('#__extensions'))
                ->set($db->quoteName('params') . ' = :params')
                ->where($db->quoteName('extension_id') . ' = :id')
                ->bind(':params', $json)
                ->bind(':id', $id, ParameterType::INTEGER);

            $db->setQuery($query);
            $db->execute();
        }
    }

    private function findPlugin(DatabaseInterface $db, string $element): ?object
    {
        $query = $db->getQuery(true)
            ->select($db->quoteName(['extension_id', 'enabled', 'params']))
            ->from($db->quoteName('#__extensions'))
            ->where($db->quoteName('element') . ' = :element')
            ->where($db->quoteName('folder') . ' = ' . $db->quote('system'))
            ->where($db->quoteName('type') . ' = ' . $db->quote('plugin'))
            ->bind(':element', $element);

        $db->setQuery($query);

        return $db->loadObject() ?: null;
    }

    private function setEnabled(DatabaseInterface $db, int $extensionId, int $enabled): void
    {
        $query = $db->getQuery(true)
            ->update($db->quoteName('#__extensions'))
            ->set($db->quoteName('enabled') . ' = :enabled')
            ->where($db->quoteName('extension_id') . ' = :id')
            ->bind(':enabled', $enabled, ParameterType::INTEGER)
            ->bind(':id', $extensionId, ParameterType::INTEGER);

        $db->setQuery($query);
        $db->execute();
    }

    private function showPostInstallMessage(string $type): void
    {
        // Installing from the command line: nothing to draw a card in.
        if (!Factory::getApplication()->isClient('administrator')) {
            return;
        }

        $db  = Factory::getContainer()->get(DatabaseInterface::class);
        $own = $this->findPlugin($db, self::ELEMENT);

        if (!$own) {
            return;
        }

        $url = 'index.php?option=com_plugins&task=plugin.edit&extension_id=' . (int) $own->extension_id;

        $messageKey = $type === 'update'
            ? 'PLG_SYSTEM_CSLOGINREGISTRATIONREDIRECTS_POSTINSTALL_UPDATED'
            : 'PLG_SYSTEM_CSLOGINREGISTRATIONREDIRECTS_POSTINSTALL_INSTALLED';

        $escape  = static fn (string $text): string => htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $title   = $escape(Text::_('PLG_SYSTEM_CSLOGINREGISTRATIONREDIRECTS'));
        $message = $escape(Text::_($messageKey));
        $button  = $escape(Text::_('PLG_SYSTEM_CSLOGINREGISTRATIONREDIRECTS_POSTINSTALL_OPEN'));

        $replacedHtml = '';
        foreach ($this->replaced as $element) {
            $replacedHtml .= '<p class="card-text">'
                . $escape(Text::_('PLG_SYSTEM_CSLOGINREGISTRATIONREDIRECTS_POSTINSTALL_REPLACED_' . strtoupper($element)))
                . '</p>';
        }

        echo '<div class="card mb-3" style="margin: 20px 0;">'
            . '<div class="card-body">'
            . '<h3 class="card-title">' . $title . '</h3>'
            . '<p class="card-text">' . $message . '</p>'
            . $replacedHtml
            . '<a href="' . $url . '" class="btn btn-primary text-white">'
            . '<span class="icon-cog" aria-hidden="true"></span> '
            . $button
            . '</a>'
            . '</div></div>';
    }
};
