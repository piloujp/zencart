<?php

declare(strict_types=1);
/**
 * @copyright Copyright 2003-2026 Zen Cart Development Team
 * @license http://www.zen-cart.com/license/2_0.txt GNU Public License V2.0
 * @version $Id: pilou2/pilouJP 2026 Oct 07 Modified in v3.0.0-dev $
 */

namespace Zencart\ViewBuilders;

use Zencart\FileSystem\FileSystem;
use Zencart\PluginManager\PluginManager;
use Zencart\PluginSupport\InstallerFactory;
use Zencart\PluginSupport\PluginManifest;
use Zencart\PluginSupport\PluginStatus;
use Zencart\ResourceLoaders;
use Zencart\Templates\TemplateSelect;
use \ZipArchive;

/**
 * @since ZC v1.5.8
 */
class PluginManagerController extends BaseController
{
    protected PluginManager $pluginManager;
    protected InstallerFactory $installerFactory;
    protected PluginManifest $pluginManifest;
    protected TemplateSelect $templateSelect;

    /**
     * @since ZC v1.5.8
     */
    public function init(PluginManager $pluginManager, InstallerFactory $installerFactory): void
    {
        $this->pluginManager = $pluginManager;
        $this->installerFactory = $installerFactory;

        $this->pluginManifest = new PluginManifest();
    }

    /**
     * @since ZC v3.0.0
     */
    public function lastLocalVersion(): false|string
    {
        return $this->pluginManager->getLatestLocalVersion($this->currentFieldValue('unique_key'));
    }

    /**
     * @since ZC v3.0.0
     */
    public function latestAvailable(): false|array
    {
        if (isset($this->pluginManager->getPluginsDownloadAvailable()[$this->currentFieldValue('unique_key')]['latest_plugin_version'])) {
            return $this->pluginManager->getPluginsDownloadAvailable()[$this->currentFieldValue('unique_key')];
        }
        return false;
    }

    /**
     * @since ZC v2.2.0
     */
    protected function getManifest(string $unique_key, string $version): ?array
    {
        return $this->pluginManifest->get($unique_key, $version);
    }

    /**
     * @since ZC v2.2.0
     */
    protected function removesUnencapsulatedVersion(string $unique_key, string $version): bool
    {
        return $this->pluginManifest->removesUnencapsulatedVersion($unique_key, $version);
    }

    /**
     * @since ZC v3.0.0
     */
    protected function isSelectableTemplate(string $unique_key, string $version): bool
    {
        return $this->pluginManifest->isSelectableTemplate($unique_key, $version);
    }

    /**
     * @since ZC v3.0.0
     */
    protected function getSelectableTemplateKey(string $unique_key, string $version): ?string
    {
        return $this->pluginManifest->getSelectableTemplateKey($unique_key, $version);
    }

    /**
     * @since ZC v1.5.8
     */
    protected function processDefaultAction(): void
    {
        if ($this->currentFieldValue('unique_key') === null) {
            zen_redirect(zen_href_link(FILENAME_PLUGIN_MANAGER));
        }

        $unique_key = $this->currentFieldValue('unique_key');
        $version = $this->currentFieldValue('version');
        $status = (int)$this->currentFieldValue('status');

        $this->setBoxHeader('<h4>' . zen_lookup_admin_menu_language_override('plugin_name', $unique_key, $this->currentFieldValue('name')) . '</h4>');
        if ($status === PluginStatus::ENABLED || $status === PluginStatus::DISABLED) { // check status for installed plugins, enabled or disabled
            $this->setBoxContent('<br>' . sprintf(TEXT_VERSION_INSTALLED, $version));
        } else {
            $this->setBoxContent('<br>' . sprintf(TEXT_VERSION_ON_DISK, $this->pluginManager->getPluginsVersionsOnDisk($unique_key))); // List available versions on disk for plugins not installed
        }
        $this->setBoxContent(TEXT_INFO_DESCRIPTION . '<br>' . zen_lookup_admin_menu_language_override('plugin_description', $unique_key, $this->currentFieldValue('description')));

        if (!empty($this->currentFieldValue('author'))) {
            $this->setBoxContent(
                sprintf(TEXT_PLUGIN_AUTHOR, $this->currentFieldValue('author'))
            );
        }

        if ($status === PluginStatus::NOT_INSTALLED) {
            $this->setBoxContent(
                '<a href="' . zen_href_link(
                    FILENAME_PLUGIN_MANAGER,
                    $this->pageLink() . '&' . $this->colKeyLink() . '&action=install'
                ) . '" class="btn btn-primary" role="button">' . TEXT_INSTALL . '</a>'
            );
        }

        if ($this->latestAvailable()) {
            if (isset($this->latestAvailable()['new_plugin_exists_for_this_zc_version'])) { // new plugin version available for download and compatible with this ZC version
                $this->setBoxContent(
                    sprintf(TEXT_NEW_PLUGIN_DOWNLOAD_AVAILABLE, $this->latestAvailable()['latest_plugin_version'], $this->latestAvailable()['link'])
                );
            } else { // new plugin version available for download but ZC version compatibility could not checked or is not listed as compatible
                $this->setBoxContent(
                    sprintf(TEXT_NEW_PLUGIN_DOWNLOAD_POSSIBLY_AVAILABLE, $this->latestAvailable()['latest_plugin_version'], $this->latestAvailable()['link'])
                );
            }
            $this->setBoxContent(
                '<a href="' . zen_href_link(
                    FILENAME_PLUGIN_MANAGER,
                    $this->pageLink() . '&' . $this->colKeyLink() . '&action=download'
                ) . '" class="btn btn-primary" role="button">' . TEXT_DOWNLOAD_AVAILABLE . '</a>'
            );
        } elseif (!empty($this->currentFieldValue('zc_contrib_id'))) {
            $this->setBoxContent(
                sprintf(TEXT_PLUGIN_DOWNLOAD_PAGE, $this->currentFieldValue('zc_contrib_id'))
            );
        }

        if ($this->pluginManager->isUpgradeAvailable($unique_key, $version)) {
            $this->setBoxContent(
                '<a href="' . zen_href_link(
                    FILENAME_PLUGIN_MANAGER,
                    $this->pageLink() . '&' . $this->colKeyLink() . '&action=upgrade'
                ) . '" class="btn btn-primary" role="button">' . TEXT_UPGRADE_AVAILABLE . '</a>'
            );
        }

        if ($status === PluginStatus::ENABLED) {
            /**
             * Template packages have a 'template' array within their manifest and
             * are enabled/disabled via the "Template Selection" tool, so the 'Disable'
             * action isn't displayed by the "Plugin Manager".
             */
            if (!$this->isSelectableTemplate($unique_key, $version)) {
                $this->setBoxContent(
                    '<a href="' . zen_href_link(
                        FILENAME_PLUGIN_MANAGER,
                        $this->pageLink() . '&' . $this->colKeyLink() . '&action=disable'
                    ) . '" class="btn btn-primary" role="button">' . TEXT_DISABLE . '</a>'
                );
            }
        } elseif ($status === PluginStatus::DISABLED) {
            $this->setBoxContent(
                '<a href="' . zen_href_link(
                    FILENAME_PLUGIN_MANAGER,
                    $this->pageLink() . '&' . $this->colKeyLink() . '&action=enable'
                ) . '" class="btn btn-primary" role="button">' . TEXT_ENABLE . '</a>'
            );
        }
        if ($status === PluginStatus::DISABLED || $status === PluginStatus::ENABLED) {
            $btn_type = 'primary';
            if ($this->isSelectableTemplate($unique_key, $version)) {
                $plugin_template_key = $this->getSelectableTemplateKey($unique_key, $version);
                if ($plugin_template_key !== null) {
                    if ($this->setActiveTemplateWarning($plugin_template_key) === true) {
                        $btn_type = 'warning';
                    }
                    if ($this->setParentTemplateWarning($plugin_template_key) === true) {
                        $btn_type = 'warning';
                    }
                }
            }
            $this->setBoxContent(
                '<a href="' . zen_href_link(
                    FILENAME_PLUGIN_MANAGER,
                    $this->pageLink() . '&' . $this->colKeyLink() . '&action=uninstall'
                ) . '" class="btn btn-' . $btn_type . '" role="button">' . TEXT_UNINSTALL . '</a>'
            );
        }

        if ($this->pluginManager->hasPluginVersionsToClean($unique_key, $version)) {
            $this->setBoxContent(TEXT_INFO_CLEANUP);
            $this->setBoxContent(
                '<a href="' . zen_href_link(
                    FILENAME_PLUGIN_MANAGER,
                    $this->pageLink() . '&' . $this->colKeyLink() . '&action=cleanup'
                ) . '" class="btn btn-primary" role="button">' . TEXT_CLEANUP . '</a>'
            );
        }
    }

    /**
     * @since ZC v3.0.0
     */
    protected function setActiveTemplateWarning(string $template): bool
    {
        $this->templateSelect ??= new TemplateSelect();
        foreach ($this->templateSelect->getAllActiveTemplates() as $selectedTemplate) {
            if (($selectedTemplate['template_dir'] ?? null) === $template) {
                $this->setBoxContent(
                    \zen_black_line() .
                    sprintf(WARNING_TEMPLATE_IS_ACTIVE, zen_href_link(FILENAME_TEMPLATE_SELECT), BOX_TOOLS_TEMPLATE_SELECT)
                );
                return true;
            }
        }
        return false;
    }

    /**
     * @since ZC v3.0.0
     */
    protected function setParentTemplateWarning(string $template): bool
    {
        $this->templateSelect ??= new TemplateSelect();
        if ($this->templateSelect->isActiveParentTemplate($template) === true) {
            $this->setBoxContent(
                \zen_black_line() .
                sprintf(WARNING_TEMPLATE_IS_ACTIVE_PARENT, zen_href_link(FILENAME_TEMPLATE_SELECT), BOX_TOOLS_TEMPLATE_SELECT)
            );
            return true;
        }
        return false;
    }

    /**
     * @since ZC v1.5.8
     */
    protected function processActionInstall(): void
    {
        $unique_key = $this->currentFieldValue('unique_key');

        $this->setBoxHeader('<h4>' . zen_lookup_admin_menu_language_override('plugin_name', $unique_key, $this->currentFieldValue('name')) . '</h4>');
        $this->setBoxForm(
            zen_draw_form('plugininstall', FILENAME_PLUGIN_MANAGER, $this->pageLink() . '&' . $this->colKeyLink() . '&action=doInstall', 'post', 'class="form-horizontal"')
        );
        $this->setBoxContent('<br>' . TEXT_INFO_DESCRIPTION . '<br>' . zen_lookup_admin_menu_language_override('plugin_description', $unique_key, $this->currentFieldValue('description')));
        $versions = $this->pluginManager->getPluginVersionsForPlugin($unique_key);
        $hasMultiple = (count($versions) > 1);
        $firstKey = key($versions);
        $removes_unencapsulated = false;
        if ($hasMultiple) {
            foreach ($versions as $version) {
                $checked = ($version['version'] == $firstKey);
                $removes_footnote = '';
                if ($this->removesUnencapsulatedVersion($unique_key, $version['version']) === true) {
                    $removes_unencapsulated = true;
                    $removes_footnote = '<b><sup class="text-danger">1</sup></b>';
                }
                $this->setBoxContent('<br><label class="radio-inline">' . zen_draw_radio_field('version', $version['version'], $checked) . $version['version'] . $removes_footnote);
            }
        }
        if (!$hasMultiple) {
            $this->setBoxContent(zen_draw_hidden_field('version', $firstKey));
            $removes_unencapsulated = $this->removesUnencapsulatedVersion($unique_key, $firstKey);
        }

        if ($removes_unencapsulated === true) {
            $removes_footnote = ($hasMultiple === true) ? '<sup>1</sup>' : '';
            $this->setBoxContent(
                '<span class="text-danger">' .
                    $removes_footnote .
                    WARNING_NONENCAPSULATED_REMOVAL .
                '</span>'
            );
        }

        $this->setBoxContent(
            '<br><button type="submit" class="btn btn-primary">'
            . TEXT_INSTALL . '</button> <a href="' . zen_href_link(
                FILENAME_PLUGIN_MANAGER,
                $this->pageLink() . '&' . $this->colKeyLink()
            ) . '" class="btn btn-default" role="button">' . IMAGE_CANCEL . '</a>'
        );
    }

    /**
     * @since ZC v1.5.8
     */
    protected function processActionDoInstall(): void
    {
        if (!$this->request->has('version')) {
            zen_redirect(
                zen_href_link(
                    FILENAME_PLUGIN_MANAGER,
                    $this->pageLink() . '&' . $this->colKeyLink()
                )
            );
        }

        $unique_key = $this->currentFieldValue('unique_key');
        $version = $this->request->input('version');
        $installer = $this->installerFactory->make($unique_key, $version);
        $installed = $installer->processInstall($unique_key, $version);
        if (!$installed) {
            $this->outputMessageList($installer->getErrorContainer()->getFriendlyErrors(), 'error');
            zen_redirect(
                zen_href_link(
                    FILENAME_PLUGIN_MANAGER,
                    $this->pageLink() . '&' . $this->colKeyLink()
                )
            );
        }
        $this->messageStack->add_session(TEXT_INSTALL_SUCCESS, 'success');
        zen_redirect(
            zen_href_link(
                FILENAME_PLUGIN_MANAGER,
                $this->pageLink() . '&' . $this->colKeyLink()
            )
        );
    }

    /**
     * @since ZC v1.5.8
     */
    protected function processActionUninstall(): void
    {
        $unique_key = $this->currentFieldValue('unique_key');
        $version = $this->currentFieldValue('version');
        $this->setBoxHeader('<h4>' . zen_lookup_admin_menu_language_override('plugin_name', $unique_key, $this->currentFieldValue('name')) . '</h4>');
        $this->setBoxForm(
            zen_draw_form(
                'pluginuninstall',
                FILENAME_PLUGIN_MANAGER,
                $this->pageLink() . '&' . $this->colKeyLink() . '&action=doUninstall',
                'post',
                'class="form-horizontal"'
            ) . zen_draw_hidden_field('version', $version)
        );
        $this->setBoxContent('<br>' . TEXT_CONFIRM_UNINSTALL . '<br>');

        $installer = $this->installerFactory->make($unique_key, $version);
        $additional_content = $installer->processPreUninstall($unique_key, $version);
        foreach ($additional_content as $content) {
            $this->setBoxContent($content);
        }

        if ($this->isSelectableTemplate($unique_key, $version)) {
            $plugin_template_key = $this->getSelectableTemplateKey($unique_key, $version);
            if ($plugin_template_key !== null) {
                $this->setActiveTemplateWarning($plugin_template_key);
                $this->setParentTemplateWarning($plugin_template_key);
            }
        }

        $this->setBoxContent(
            '<br><button type="submit" class="btn btn-danger">'
            . TEXT_UNINSTALL . '</button> <a href="' . zen_href_link(
                FILENAME_PLUGIN_MANAGER,
                $this->pageLink() . '&' . $this->colKeyLink()
            ) . '" class="btn btn-default" role="button">' . IMAGE_CANCEL . '</a>'
        );
    }

    /**
     * @since ZC v1.5.8
     */
    protected function processActionDoUninstall(): void
    {
        if (!$this->request->has('version')) {
            zen_redirect(
                zen_href_link(
                    FILENAME_PLUGIN_MANAGER,
                    $this->pageLink() . '&' . $this->colKeyLink()
                )
            );
        }
        $installer = $this->installerFactory->make($this->currentFieldValue('unique_key'), $this->request->input('version'));
        $uninstalled = $installer->processUninstall($this->currentFieldValue('unique_key'), $this->request->input('version'));
        if (!$uninstalled) {
            $this->outputMessageList($installer->getErrorContainer()->getFriendlyErrors(), 'error');
            zen_redirect(
                zen_href_link(
                    FILENAME_PLUGIN_MANAGER,
                    $this->pageLink() . '&' . $this->colKeyLink()
                )
            );
        }
        $this->notify('NOTIFY_PLUGINMANAGER_DO_UNINSTALL', ['plugin_key' => $this->currentFieldValue('unique_key'), 'version' => $this->request->input('version')]);

        $this->messageStack->add_session(TEXT_UNINSTALL_SUCCESS, 'success');
        zen_redirect(
            zen_href_link(
                FILENAME_PLUGIN_MANAGER,
                $this->pageLink() . '&' . $this->colKeyLink()
            )
        );
    }

    /**
     * @since ZC v3.0.0
     */
    protected function processActionDownload(): void
    {
        if (!$this->latestAvailable()) {
            zen_redirect(
                zen_href_link(
                    FILENAME_PLUGIN_MANAGER,
                    $this->pageLink() . '&' . $this->colKeyLink()
                )
            );
        }
        $this->setBoxHeader('<h4>' . zen_lookup_admin_menu_language_override('plugin_name', $this->currentFieldValue('unique_key'), $this->currentFieldValue('name')) . '</h4>');
        $this->setBoxForm(zen_draw_form('plugindownload', FILENAME_PLUGIN_MANAGER, $this->pageLink() . '&' . $this->colKeyLink() . '&action=doDownload', 'post', 'class="form-horizontal"'));
        $this->setBoxContent(sprintf(TEXT_NEW_PLUGIN_DOWNLOAD_AVAILABLE, $this->latestAvailable()['latest_plugin_version'], $this->latestAvailable()['link']));

        $this->setBoxContent(
            '<br><button type="submit" class="btn btn-primary">'
            . TEXT_DOWNLOAD . '</button> <a href="' . zen_href_link(
                FILENAME_PLUGIN_MANAGER,
                $this->pageLink() . '&' . $this->colKeyLink()
            ) . '" class="btn btn-default" role="button">' . IMAGE_CANCEL . '</a>'
        );
    }

    /**
     * @since ZC v3.0.0
     */
    protected function processActionDoDownload(): void
    {
        if ($this->latestAvailable() === false) {
            $this->messageStack->add_session('NO VERSION', 'error');
            zen_redirect(zen_href_link(FILENAME_PLUGIN_MANAGER, $this->pageLink() . '&' . $this->colKeyLink()));
        }
        $version = $this->latestAvailable()['latest_plugin_version'];

        $remoteZipFolder  = basename($this->latestAvailable()['link']); // Extract plugin base name used as folder name on ZC server
        $localZipFile  = DIR_FS_DOWNLOAD . $this->currentFieldValue('unique_key') . '.zip'; // Where to save the temporary ZIP
        $targetFolder  = '/' . $version . '/'; // The folder to be extracted, INSIDE the ZIP
        $extractToDir  = DIR_FS_CATALOG . 'zc_plugins/' . $this->currentFieldValue('unique_key') . '/';   // Folder where the extracted files are to be saved

        $versionServer = new \VersionServer();
        $response = $versionServer->getPluginFile($remoteZipFolder);

        if ($response === false) {
            $this->messageStack->add_session(TEXT_ZIP_CURL_ERROR, 'error');
            zen_redirect(
                zen_href_link(
                    FILENAME_PLUGIN_MANAGER,
                    $this->pageLink() . '&' . $this->colKeyLink()
                )
            );
        } elseif (isset(json_decode($response)['error'])) {
            $this->messageStack->add_session(json_decode($response)['error'], 'error');
            zen_redirect(
                zen_href_link(
                    FILENAME_PLUGIN_MANAGER,
                    $this->pageLink() . '&' . $this->colKeyLink()
                )
            );
        }
        if (file_put_contents($localZipFile, $response) !== false) {
            $zip = new ZipArchive();
            if ($zip->open($localZipFile) === TRUE) {
                // Loop through every file inside the archive
                for ($i = 0; $i < $zip->numFiles; $i++) {
                    $filename = $zip->getNameIndex($i);

                    // Check if the file path inside the ZIP contains the target folder, skip if not
                    if (strpos($filename, $targetFolder) < 0) {
                        continue;
                    }

                    // Keep only the partial path
                    $zipPath = explode('/', $filename, 4); // plugins zip structure generally like "zc_plugins/PluginUniqueKey/Version/files&subfolders"
                    if (!empty($zipPath[3])) {
                        if (str_starts_with($zipPath[3], $version)) {
                            $partialPath = $zipPath[3];
                        } else { // Some zip structures start directly with zc_plugins folder content like this: "PluginUniqueKey/Version/files&subfolders"
                            $partialPath = $zipPath[2] . '/' . $zipPath[3];
                        }
                    }
                    if (empty($partialPath) || substr($partialPath, -1) === '/') {
                        continue;
                    }

                    $fullOutputPath = $extractToDir . $partialPath;
                    $directoryPath = dirname($fullOutputPath);
                    if (!is_dir($directoryPath)) {
                        mkdir($directoryPath, 0777, true);
                    }

                    // Extract the file data stream
                    $inputStream = $zip->getStream($filename);
                    $outputStream = fopen($fullOutputPath, 'w');

                    if ($inputStream && $outputStream) {
                        stream_copy_to_stream($inputStream, $outputStream);
                        fclose($inputStream);
                        fclose($outputStream);
                    }
                }
                $zip->close();
            } else {
                $errorNb = $zip->open($localZipFile);
                $errorMessage = ($errorNb > 0 && $errorNb < 24) ? constant('TEXT_ZIP_ERROR_MESSAGE_' . (string)$errorNb) : TEXT_ZIP_DOWNLOAD_ERROR; // returns Zip library error message (nb from 1 to 23) or a generic error message
                unlink($localZipFile);
                $this->messageStack->add_session($errorMessage, 'error');
                zen_redirect(
                    zen_href_link(
                        FILENAME_PLUGIN_MANAGER,
                        $this->pageLink() . '&' . $this->colKeyLink()
                    )
                );
            }
        } else {
            $this->messageStack->add_session(TEXT_ZIP_TEMP_ERROR, 'error'); // was not able to create the temporary zip file from download
            zen_redirect(
                zen_href_link(
                    FILENAME_PLUGIN_MANAGER,
                    $this->pageLink() . '&' . $this->colKeyLink()
                )
            );
        }

        if (file_exists($localZipFile)) {
            unlink($localZipFile);
        }

        if (empty($this->currentFieldValue('version'))) { // For plugins not installed
            $oldversion = '';
            $getPara = '';
        } else {
            $oldversion = $this->currentFieldValue('version');
            $getPara = '&action=upgrade';
        }
        $this->notify('NOTIFY_PLUGINMANAGER_DO_DOWNLOAD', ['plugin_key' => $this->currentFieldValue('unique_key'), 'version' => $version, 'old_version' => $oldversion]);

        $this->messageStack->add_session(sprintf(TEXT_DOWNLOAD_SUCCESS, $version), 'success');
        zen_redirect(
            zen_href_link(
                FILENAME_PLUGIN_MANAGER,
                $this->pageLink() . '&' . $this->colKeyLink() . $getPara
            )
        );
    }

    /**
     * @since ZC v1.5.8
     */
    protected function processActionUpgrade(): void
    {
        if (!$this->pluginManager->isUpgradeAvailable($this->currentFieldValue('unique_key'), $this->currentFieldValue('version'))) {
            zen_redirect(
                zen_href_link(
                    FILENAME_PLUGIN_MANAGER,
                    $this->pageLink() . '&' . $this->colKeyLink()
                )
            );
        }
        $unique_key = $this->currentFieldValue('unique_key');
        $versions = $this->pluginManager->getVersionsForUpgrade($this->currentFieldValue('unique_key'), $this->currentFieldValue('version'));
        $this->setBoxHeader('<h4>' . zen_lookup_admin_menu_language_override('plugin_name', $unique_key, $this->currentFieldValue('name')) . '</h4>');
        $this->setBoxForm(zen_draw_form('pluginupgrade', FILENAME_PLUGIN_MANAGER, $this->pageLink() . '&' . $this->colKeyLink() . '&action=confirmUpgrade', 'post', 'class="form-horizontal"'));
        $this->setBoxContent('<br>' . TEXT_INFO_UPGRADE . '<br>');
        $firstKey = key($versions);
        foreach ($versions as $version) {
            $checked = ($version == $firstKey);
            $this->setBoxContent('<br><label class="radio-inline">' . zen_draw_radio_field('version', $version, $checked) . $version);
        }

        $this->setBoxContent(
            '<br><button type="submit" class="btn btn-primary">'
            . TEXT_UPGRADE . '</button> <a href="' . zen_href_link(
                FILENAME_PLUGIN_MANAGER,
                $this->pageLink() . '&' . $this->colKeyLink()
            ) . '" class="btn btn-default" role="button">' . IMAGE_CANCEL . '</a>'
        );
    }

    /**
     * @since ZC v1.5.8
     */
    protected function processActionConfirmUpgrade(): void
    {
        $error = false;
        $versions = $this->pluginManager->getVersionsForUpgrade($this->currentFieldValue('unique_key'), $this->currentFieldValue('version'));
        if (!$this->pluginManager->isUpgradeAvailable($this->currentFieldValue('unique_key'), $this->currentFieldValue('version'))) {
            $error = true;
        }
        if (!$this->request->has('version')) {
            $error = true;
        }
        if (!in_array($this->request->input('version'), $versions)) {
            $error = true;
        }
        if ($error) {
            zen_redirect(
                zen_href_link(
                    FILENAME_PLUGIN_MANAGER,
                    $this->pageLink() . '&' . $this->colKeyLink()
                )
            );
        }
        $this->setBoxHeader('<h4>' . zen_lookup_admin_menu_language_override('plugin_name', $this->currentFieldValue('unique_key'), $this->currentFieldValue('name')) . '</h4>');
        $this->setBoxForm(zen_draw_form(
            'pluginupgrade',
            FILENAME_PLUGIN_MANAGER,
            $this->pageLink() . '&' . $this->colKeyLink() . '&action=doUpgrade',
            'post',
            'class="form-horizontal"'
        ) . zen_draw_hidden_field('version', $this->request->input('version')));
        $this->setBoxContent(
            '<br>' . TEXT_CONFIRM_UPGRADE . '<br>' . sprintf(TEXT_INFO_UPGRADE_CONFIRM, $this->request->input('version')) . '<br><br>' . TEXT_INFO_UPGRADE_WARNING
        );

        $installer = $this->installerFactory->make($this->currentFieldValue('unique_key'), $this->request->input('version'));
        $additional_content = $installer->processPreConfirmUpgrade($this->currentFieldValue('unique_key'), $this->request->input('version'), $this->currentFieldValue('version'));
        foreach ($additional_content as $content) {
            $this->setBoxContent($content);
        }

        $this->setBoxContent(
            '<br><button type="submit" class="btn btn-primary">'
            . TEXT_UPGRADE . '</button> <a href="' . zen_href_link(
                FILENAME_PLUGIN_MANAGER,
                $this->pageLink() . '&' . $this->colKeyLink()
            ) . '" class="btn btn-default" role="button">' . IMAGE_CANCEL . '</a>'
        );
    }

    /**
     * @since ZC v1.5.8
     */
    protected function processActionDoUpgrade(): void
    {
        $error = false;
        $versions = $this->pluginManager->getVersionsForUpgrade($this->currentFieldValue('unique_key'), $this->currentFieldValue('version'));
        if (!$this->pluginManager->isUpgradeAvailable($this->currentFieldValue('unique_key'), $this->currentFieldValue('version'))) {
            $error = true;
        }
        if ((!$this->request->has('version'))) {
            $error = true;
        }
        if (!in_array($this->request->input('version'), $versions)) {
            $error = true;
        }
        if ($error) {
            zen_redirect(zen_href_link(FILENAME_PLUGIN_MANAGER, $this->pageLink() . '&' . $this->colKeyLink()));
        }
        $installer = $this->installerFactory->make($this->currentFieldValue('unique_key'), $this->request->input('version'));
        $upgraded = $installer->processUpgrade($this->currentFieldValue('unique_key'), $this->request->input('version'), $this->currentFieldValue('version'));
        if (!$upgraded) {
            $this->outputMessageList($installer->getErrorContainer()->getFriendlyErrors(), 'error');
            zen_redirect(
                zen_href_link(
                    FILENAME_PLUGIN_MANAGER,
                    $this->pageLink() . '&' . $this->colKeyLink()
                )
            );
        }
        $this->notify('NOTIFY_PLUGINMANAGER_DO_UPGRADE', ['plugin_key' => $this->currentFieldValue('unique_key'), 'version' => $this->request->input('version'), 'old_version' => $this->currentFieldValue('version')]);

        $this->messageStack->add_session(TEXT_UPGRADE_SUCCESS, 'success');
        zen_redirect(
            zen_href_link(
                FILENAME_PLUGIN_MANAGER,
                $this->pageLink() . '&' . $this->colKeyLink()
            )
        );
    }

    /**
     * @since ZC v1.5.8
     */
    protected function processActionCleanUp(): void
    {
        $versions = $this->pluginManager->getPluginVersionsToClean($this->currentFieldValue('unique_key'), $this->currentFieldValue('version'));
        $this->setBoxHeader('<h4>' . zen_output_string_protected(zen_lookup_admin_menu_language_override('plugin_name', $this->currentFieldValue('unique_key'), $this->currentFieldValue('name'))) . '</h4>');
        $this->setBoxForm(
            zen_draw_form(
                'pluginupgrade',
                FILENAME_PLUGIN_MANAGER,
                $this->pageLink() . '&' . $this->colKeyLink() . '&action=confirmCleanUp',
                'post',
                'class="form-horizontal"'
            )
        );
        $this->setBoxContent('<br>' . TEXT_INFO_SELECT_CLEAN . '<br>');
        foreach ($versions as $version) {
            $this->setBoxContent('<br>' . zen_draw_checkbox_field('version[]', $version['version']) . ' ' . $version['version']);
        }
        $this->setBoxContent(
            '<br><button type="submit" class="btn btn-danger">'
            . TEXT_CONFIRM . '</button> <a href="' . zen_href_link(
                FILENAME_PLUGIN_MANAGER,
                $this->pageLink() . '&' . $this->colKeyLink()
            ) . '" class="btn btn-default" role="button">' . IMAGE_CANCEL . '</a>'
        );
    }

    /**
     * @since ZC v1.5.8
     */
    protected function processActionConfirmCleanUp(): void
    {
        $versions = $this->selectedCleanupVersions();
        if (empty($versions)) {
            zen_redirect(
                zen_href_link(
                    FILENAME_PLUGIN_MANAGER,
                    $this->pageLink() . '&' . $this->colKeyLink() . '&action=cleanup'
                )
            );
        }
        $this->setBoxHeader('<h4>' . zen_lookup_admin_menu_language_override('plugin_name', $this->currentFieldValue('unique_key'), $this->currentFieldValue('name')) . '</h4>');
        $this->setBoxForm(zen_draw_form(
            'pluginupgrade',
            FILENAME_PLUGIN_MANAGER,
            $this->pageLink() . '&' . $this->colKeyLink() . '&action=doCleanUp',
            'post',
            'class="form-horizontal"'
        ));
        $this->setBoxContent('<br>' . TEXT_INFO_CONFIRM_CLEAN . '<br>');
        foreach ($versions as $version) {
            $this->setBoxContent(
                '<br>' . zen_output_string_protected($version) . zen_draw_hidden_field('version[]', $version)
            );
        }
        $this->setBoxContent(
            '<br><button type="submit" class="btn btn-danger">'
            . TEXT_CONFIRM . '</button> <a href="' . zen_href_link(
                FILENAME_PLUGIN_MANAGER,
                $this->pageLink() . '&' . $this->colKeyLink()
            ) . '" class="btn btn-default" role="button">' . IMAGE_CANCEL . '</a>'
        );
    }

    /**
     * @since ZC v1.5.8
     */
    protected function processActionDoCleanup(): void
    {
        $versions = $this->selectedCleanupVersions();
        if (empty($versions)) {
            zen_redirect(
                zen_href_link(
                    FILENAME_PLUGIN_MANAGER,
                    $this->pageLink() . '&' . $this->colKeyLink() . '&action=cleanup'
                )
            );
        }
        $error = '';
        foreach ($versions as $version) {
            $path = $this->cleanupVersionPath($version);
            if ($path === null || !(new FileSystem())->deleteDirectory($path) || is_dir($path)) {
                $error .= " :" . DIR_FS_CATALOG . 'zc_plugins/'
                    . $this->currentFieldValue('unique_key') . '/' . $version;
            }
        }
        if ($error === '') {
            $this->messageStack->add_session(TEXT_CLEANUP_SUCCESS, 'success');
        } else {
            $this->messageStack->add_session(TEXT_CLEANUP_ERROR . $error, 'error');
        }
        $this->notify(
            'NOTIFY_PLUGINMANAGER_DO_CLEANUP',
            ['plugin_key' => $this->currentFieldValue('unique_key'), 'version' => $versions]
        );

        zen_redirect(
            zen_href_link(
                FILENAME_PLUGIN_MANAGER,
                $this->pageLink() . '&' . $this->colKeyLink()
            )
        );
    }

    /**
     * @since ZC v2.3.0
     *
     * @return list<string>
     */
    protected function selectedCleanupVersions(): array
    {
        if (!$this->request->has('version') || !is_array($this->request->input('version'))) {
            return [];
        }

        $allowedVersions = array_column(
            $this->pluginManager->getPluginVersionsToClean(
                $this->currentFieldValue('unique_key'),
                $this->currentFieldValue('version')
            ),
            'version'
        );
        $allowedVersions = array_flip($allowedVersions);

        $versions = [];
        foreach ($this->request->input('version') as $version) {
            if (!is_string($version) || !isset($allowedVersions[$version]) || !$this->isSafeCleanupVersion($version)) {
                continue;
            }
            $versions[] = $version;
        }

        return array_values(array_unique($versions));
    }

    /**
     * @since ZC v2.3.0
     */
    protected function isSafeCleanupVersion(string $version): bool
    {
        return $version !== ''
            && $version !== '.'
            && $version !== '..'
            && !str_contains($version, '/')
            && !str_contains($version, '\\');
    }

    /**
     * @since ZC v2.3.0
     */
    protected function cleanupVersionPath(string $version): ?string
    {
        $pluginRoot = realpath(DIR_FS_CATALOG . 'zc_plugins/' . $this->currentFieldValue('unique_key'));
        if ($pluginRoot === false) {
            return null;
        }

        $path = realpath($pluginRoot . DIRECTORY_SEPARATOR . $version);
        if ($path === false || dirname($path) !== $pluginRoot) {
            return null;
        }

        return $path;
    }

    /**
     * @since ZC v1.5.8
     */
    protected function processActionEnable(): void
    {
        $this->setBoxHeader('<h4>' . zen_lookup_admin_menu_language_override('plugin_name', $this->currentFieldValue('unique_key'), $this->currentFieldValue('name')) . '</h4>');
        $this->setBoxForm(zen_draw_form(
            'pluginuninstall',
            FILENAME_PLUGIN_MANAGER,
            $this->pageLink() . '&' . $this->colKeyLink() . '&action=doEnable',
            'post',
            'class="form-horizontal"'
        ) . zen_draw_hidden_field('version', $this->currentFieldValue('version')));
        $this->setBoxContent('<br>' . TEXT_CONFIRM_ENABLE . '<br>');

        $installer = $this->installerFactory->make($this->currentFieldValue('unique_key'), $this->currentFieldValue('version'));
        $additional_content = $installer->processPreEnable($this->currentFieldValue('unique_key'), $this->currentFieldValue('version'));
        foreach ($additional_content as $content) {
            $this->setBoxContent($content);
        }

        $this->setBoxContent(
            '<br><button type="submit" class="btn btn-primary">'
            . TEXT_ENABLE . '</button> <a href="' . zen_href_link(
                FILENAME_PLUGIN_MANAGER,
                $this->pageLink() . '&' . $this->colKeyLink()
            ) . '" class="btn btn-default" role="button">' . IMAGE_CANCEL . '</a>'
        );
    }

    /**
     * @since ZC v1.5.8
     */
    protected function processActionDoEnable(): void
    {
        if (!$this->request->has('version')) {
            zen_redirect(
                zen_href_link(
                    FILENAME_PLUGIN_MANAGER,
                    $this->pageLink() . '&' . $this->colKeyLink()
                )
            );
        }
        $installer = $this->installerFactory->make($this->currentFieldValue('unique_key'), $this->request->input('version'));
        $enabled = $installer->processEnable($this->currentFieldValue('unique_key'), $this->request->input('version'));
        if (!$enabled) {
            $this->outputMessageList($installer->getErrorContainer()->getFriendlyErrors(), 'error');
            zen_redirect(
                zen_href_link(
                    FILENAME_PLUGIN_MANAGER,
                    $this->pageLink() . '&' . $this->colKeyLink()
                )
            );
        }

        $this->notify('NOTIFY_PLUGINMANAGER_DO_ENABLE', ['plugin_key' => $this->currentFieldValue('unique_key'), 'version' => $this->request->input('version')]);

        $this->messageStack->add_session(TEXT_ENABLE_SUCCESS, 'success');
        zen_redirect(
            zen_href_link(
                FILENAME_PLUGIN_MANAGER,
                $this->pageLink() . '&' . $this->colKeyLink()
            )
        );
    }

    /**
     * @since ZC v1.5.8
     */
    protected function processActionDisable(): void
    {
        $this->setBoxHeader('<h4>' . zen_lookup_admin_menu_language_override('plugin_name', $this->currentFieldValue('unique_key'), $this->currentFieldValue('name')) . '</h4>');
        $this->setBoxForm(zen_draw_form(
            'pluginuninstall',
            FILENAME_PLUGIN_MANAGER,
            $this->pageLink() . '&' . $this->colKeyLink() . '&action=doDisable',
            'post',
            'class="form-horizontal"'
        ) . zen_draw_hidden_field('version', $this->currentFieldValue('version')));
        $this->setBoxContent('<br>' . TEXT_CONFIRM_DISABLE . '<br>');

        $installer = $this->installerFactory->make($this->currentFieldValue('unique_key'), $this->currentFieldValue('version'));
        $additional_content = $installer->processPreDisable($this->currentFieldValue('unique_key'), $this->currentFieldValue('version'));
        foreach ($additional_content as $content) {
            $this->setBoxContent($content);
        }

        $this->setBoxContent(
            '<br><button type="submit" class="btn btn-danger">'
            . TEXT_DISABLE . '</button> <a href="' . zen_href_link(
                FILENAME_PLUGIN_MANAGER,
                $this->pageLink() . '&' . $this->colKeyLink()
            ) . '" class="btn btn-default" role="button">' . IMAGE_CANCEL . '</a>'
        );
    }

    /**
     * @since ZC v1.5.8
     */
    protected function processActionDoDisable(): void
    {
        if (!$this->request->has('version')) {
            zen_redirect(zen_href_link(FILENAME_PLUGIN_MANAGER, $this->pageLink() . '&' . $this->colKeyLink()));
        }
        $installer = $this->installerFactory->make($this->currentFieldValue('unique_key'), $this->request->input('version'));
        $disabled = $installer->processDisable($this->currentFieldValue('unique_key'), $this->request->input('version'));
        if (!$disabled) {
            $this->outputMessageList($installer->getErrorContainer()->getFriendlyErrors(), 'error');
            zen_redirect(
                zen_href_link(
                    FILENAME_PLUGIN_MANAGER,
                    $this->pageLink() . '&' . $this->colKeyLink()
                )
            );
        }

        $this->notify('NOTIFY_PLUGINMANAGER_DO_DISABLE', ['plugin_key' => $this->currentFieldValue('unique_key'), 'version' => $this->request->input('version')]);

        $this->messageStack->add_session(TEXT_DISABLE_SUCCESS, 'success');
        zen_redirect(zen_href_link(FILENAME_PLUGIN_MANAGER, $this->pageLink() . '&' . $this->colKeyLink()));
    }
}
