<?php

/**
 * @file JatsTemplatePlugin.php
 *
 * Copyright (c) 2003-2026 Simon Fraser University
 * Copyright (c) 2003-2026 John Willinsky
 * Distributed under the GNU GPL v3. For full terms see the file LICENSE.
 *
 * @brief JATS template plugin
 */

namespace APP\plugins\generic\jatsTemplate;

use APP\core\Application;
use APP\plugins\generic\jatsTemplate\classes\Article;
use PKP\plugins\GenericPlugin;
use PKP\plugins\Hook;

class JatsTemplatePlugin extends GenericPlugin
{
    /**
     * @copydoc Plugin::register()
     *
     * @param null|mixed $mainContextId
     */
    public function register($category, $path, $mainContextId = null)
    {
        $success = parent::register($category, $path, $mainContextId);
        $this->addLocaleData();

        if ($success && $this->getEnabled()) {
            Hook::add('OAIMetadataFormat_JATS::findJats', [$this, 'callbackFindJats']);
        }
        return $success;
    }

    /**
     * @copydoc Plugin::getDisplayName()
     */
    public function getDisplayName()
    {
        return __('plugins.generic.jatsTemplate.displayName');
    }

    /**
     * @copydoc Plugin::getDescription()
     */
    public function getDescription()
    {
        return __('plugins.generic.jatsTemplate.description');
    }

    /**
     * @copydoc Plugin::getContextSpecificPluginSettingsFile()
     */
    public function getContextSpecificPluginSettingsFile(): string
    {
        return $this->getPluginPath() . '/settings.xml';
    }

    /**
     * Prepare JATS template document
     *
     * @param $hookName string
     * @param $args array
     */
    public function callbackFindJats($hookName, $args)
    {
        $plugin = & $args[0];
        $record = & $args[1];
        $candidateFiles = & $args[2];
        $doc = & $args[3];

        if (!$doc && empty($candidateFiles)) {
            $request = Application::get()->getRequest();

            $doc = new Article();
            $doc->convertOAIToXml($record, $request);
        }

        return false;
    }
}
