<?php
/**
 * @package     Cybersalt.Plugin.System.CsLoginRegistrationRedirects
 * @copyright   Copyright (C) 2026 Cybersalt. All rights reserved.
 * @license     GNU General Public License version 2 or later
 */

namespace Cybersalt\Plugin\System\CsLoginRegistrationRedirects\Extension;

defined('_JEXEC') or die;

use Joomla\CMS\Application\CMSApplicationInterface;
use Joomla\CMS\Event\ErrorEvent;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Plugin\CMSPlugin;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Uri\Uri;
use Joomla\Component\Content\Site\Helper\RouteHelper;
use Joomla\Database\DatabaseAwareTrait;
use Joomla\Database\ParameterType;
use Joomla\Event\SubscriberInterface;

/**
 * System plugin with two redirects, each switched on separately:
 *
 * 1. Registration (params `reg_*`): after the com_users registration form is
 *    completed (option=com_users view=registration layout=complete), send the
 *    user to a chosen URL, menu item or article. Hooks `onAfterRoute`.
 *
 * 2. HikaShop login (params `hika_*`): when a Guest hits a HikaShop product or
 *    category they may not see, HikaShop answers 404. Send them to a login page
 *    with return= set so they come back after logging in. Hooks `onError`.
 *
 *    Verified on Joomla 6.1 + HikaShop 6.4: on that path the lifecycle is
 *    onAfterRoute → onError → (error renderer) → onAfterRespond.
 *    `onAfterDispatch` and `onAfterRender` DO NOT FIRE because dispatch threw,
 *    so `onError` is the only event with the response not yet sent and the
 *    input still showing the original com_hikashop route.
 *
 * This plugin replaces "CS HikaShop Login Redirect" and "CS Registration
 * Redirect"; script.php carries their settings over and removes them.
 */
final class CsLoginRegistrationRedirects extends CMSPlugin implements SubscriberInterface
{
    use DatabaseAwareTrait;

    protected $autoloadLanguage = true;

    public static function getSubscribedEvents(): array
    {
        return [
            'onAfterRoute' => 'onAfterRoute',
            'onError'      => 'onError',
        ];
    }

    /**
     * Registration redirect: intercept the post-registration "complete" view.
     */
    public function onAfterRoute(): void
    {
        if ((int) $this->params->get('reg_enabled', 0) !== 1) {
            return;
        }

        $app = $this->getApplication();

        if (!$app instanceof CMSApplicationInterface || !$app->isClient('site')) {
            return;
        }

        $input = $app->getInput();

        if ($input->get('option') !== 'com_users'
            || $input->get('view') !== 'registration'
            || $input->get('layout') !== 'complete'
        ) {
            return;
        }

        $url = $this->resolveDestination('reg', 'url') ?? '/';

        $this->maybeEnqueueMessage($app, 'reg', 'PLG_SYSTEM_CSLOGINREGISTRATIONREDIRECTS_MSG_REG_DEFAULT', 'success');

        $app->redirect($url);
    }

    /**
     * HikaShop login redirect: turn HikaShop's 404 for Guests into a login redirect.
     */
    public function onError(ErrorEvent $event): void
    {
        if ((int) $this->params->get('hika_enabled', 0) !== 1) {
            return;
        }

        $app = $this->getApplication();

        if (!$app instanceof CMSApplicationInterface || !$app->isClient('site')) {
            return;
        }

        // Only redirect Guests. Real 404s for logged-in users still 404.
        $user = $app->getIdentity();
        if ($user && !$user->guest) {
            return;
        }

        // Only redirect on 404. Other errors (500, 403 explicit, etc.) pass through.
        if ((int) $event->getError()->getCode() !== 404) {
            return;
        }

        // Only act on HikaShop routes (so this does nothing on a site without HikaShop).
        $input = $app->getInput();
        if ($input->get('option') !== 'com_hikashop') {
            return;
        }

        if (!$this->isHikashopViewInScope((string) $input->get('view'))) {
            return;
        }

        $loginUrl = $this->buildLoginRedirect();

        if ($this->wouldLoop($loginUrl)) {
            return;
        }

        $this->maybeEnqueueMessage($app, 'hika', 'PLG_SYSTEM_CSLOGINREGISTRATIONREDIRECTS_MSG_HIKA_DEFAULT', 'notice');

        $app->redirect($loginUrl);
    }

    private function isHikashopViewInScope(string $view): bool
    {
        return ($view === 'product'  && (int) $this->params->get('hika_apply_to_products', 1) === 1)
            || ($view === 'category' && (int) $this->params->get('hika_apply_to_categories', 1) === 1);
    }

    private function buildLoginRedirect(): string
    {
        $base = $this->resolveDestination('hika', 'menu')
            ?? Route::_('index.php?option=com_users&view=login', false);

        // IMPORTANT: must be the FULL URL (scheme+host+path+query). The Joomla
        // login model passes the decoded `return=` value through Uri::isInternal()
        // and DROPS it if the check fails — and a path-only URL like
        // "/en/store/product/foo" fails Uri::isInternal because the check uses
        // stripos() against Uri::base() ("https://example.com/"). Send the full
        // URL and the check passes.
        $ret = base64_encode(Uri::getInstance()->toString(['scheme', 'host', 'port', 'path', 'query']));
        $sep = str_contains($base, '?') ? '&' : '?';

        return $base . $sep . 'return=' . $ret;
    }

    /**
     * Resolve a section's chosen destination (menu item, URL or article) to a
     * URL, or null when the chosen target is empty, missing or unpublished so
     * the caller can fall back to its own default.
     */
    private function resolveDestination(string $prefix, string $defaultType): ?string
    {
        $type = (string) $this->params->get($prefix . '_redirect_type', $defaultType);

        switch ($type) {
            case 'menu':
                $itemId = (int) $this->params->get($prefix . '_redirect_menu', 0);
                if ($itemId > 0) {
                    return Route::_('index.php?Itemid=' . $itemId, false);
                }
                break;

            case 'article':
                $articleId = (int) $this->params->get($prefix . '_redirect_article', 0);
                if ($articleId > 0) {
                    return $this->getArticleRoute($articleId);
                }
                break;

            case 'url':
                $url = trim((string) $this->params->get($prefix . '_redirect_url', ''));
                if ($url !== '') {
                    return $url;
                }
                break;
        }

        return null;
    }

    private function getArticleRoute(int $articleId): ?string
    {
        $db    = $this->getDatabase();
        $query = $db->getQuery(true)
            ->select($db->quoteName(['id', 'catid', 'language', 'state']))
            ->from($db->quoteName('#__content'))
            ->where($db->quoteName('id') . ' = :id')
            ->bind(':id', $articleId, ParameterType::INTEGER);

        $db->setQuery($query);
        $article = $db->loadObject();

        if (!$article || (int) $article->state !== 1) {
            return null;
        }

        return Route::_(
            RouteHelper::getArticleRoute(
                (int) $article->id,
                (int) $article->catid,
                (string) $article->language
            ),
            false
        );
    }

    /**
     * If the configured login destination itself happens to be (or resolve
     * to) a HikaShop product/category that also denies Guests, we'd loop.
     * Refuse if the resolved URL contains com_hikashop, or if it points at
     * the same path we just came from.
     */
    private function wouldLoop(string $loginUrl): bool
    {
        if (str_contains($loginUrl, 'option=com_hikashop')) {
            return true;
        }

        $loginPath   = (string) parse_url($loginUrl, PHP_URL_PATH);
        $currentPath = (string) parse_url(Uri::getInstance()->toString(['path']), PHP_URL_PATH);

        return $loginPath !== '' && $loginPath === $currentPath;
    }

    private function maybeEnqueueMessage(CMSApplicationInterface $app, string $prefix, string $defaultKey, string $type): void
    {
        if ((int) $this->params->get($prefix . '_show_message', 1) !== 1) {
            return;
        }

        $custom = trim((string) $this->params->get($prefix . '_custom_message', ''));

        $app->enqueueMessage($custom !== '' ? $custom : Text::_($defaultKey), $type);
    }
}
