<?php
namespace Sy\Bootstrap\Component\Cms;

use Sy\Bootstrap\Lib\Url;
use Sy\Bootstrap\Lib\HeadData;
use Sy\Bootstrap\Lib\Str;
use Sy\Bootstrap\Wysiwyg\Editor;
use Sy\Bootstrap\Wysiwyg\Lib\ComponentFilter;
use Sy\Bootstrap\Wysiwyg\Lib\EditorAssets;
use Sy\Bootstrap\Wysiwyg\Lib\SlotMarker;
use Sy\Component\WebComponent;

class Content extends WebComponent {

	/**
	 * @var int
	 */
	private $id;

	/**
	 * Content translations data
	 * [
	 *   'Translation key 1' => 'Translation value 1',
	 *   'Translation key 2' => 'Translation value 2',
	 *   ...
	 * ]
	 *
	 * @var array
	 */
	private $translations;

	/**
	 * @param integer $id Content id
	 */
	public function __construct(int $id) {
		$this->id = $id;

		// Retrieve translations data
		$service = \Project\Service\Container::getInstance();
		$transArray = $service->contentTranslation->retrieveAll(['WHERE' => ['lang' => $service->lang->getLang()]]);
		$this->translations = array_combine(array_column($transArray, 'key'), array_column($transArray, 'value'));

		// Set meta title, description and canonical
		$content = $this->getContent();
		HeadData::setTitle(Str::escape(isset($this->translations[$content['title']]) ? $this->translations[$content['title']] : $content['title']));
		HeadData::setDescription(Str::escape(isset($this->translations[$content['description']]) ? $this->translations[$content['description']] : $content['description']));
		HeadData::setCanonical(PROJECT_URL . Url::build('page', 'content', ['id' => $this->id]));
		if ($this->get('mode') === 'iframe') {
			HeadData::setBase(target: '_parent');
		}
		if (isset($content['visibility']) and $content['visibility'] !== 'public') {
			HeadData::addMeta('robots', 'noindex');
		}

		$this->mount(fn () => $this->init($content));
	}

	/**
	 * Init component
	 *
	 * @param array $content
	 */
	private function init($content) {
		$this->addTranslator(__DIR__ . '/../../../lang/bootstrap-cms');
		$this->setTemplateFile(__DIR__ . '/Content.html');

		$service = \Project\Service\Container::getInstance();
		$user = $service->user->getCurrentUser();

		// User has a content related permission
		if ($user->hasPermissionAmong(['content-create', 'content-delete', 'content-update', 'content-update-inline', 'content-code', 'content-history-view'])) {
			if ($this->get('mode') === 'iframe') {
				// The iframe view IS the editor. Addressable directly, it must
				// check what the button checks: a user holding only, say,
				// `content-history-view` would otherwise get the bar, the
				// editor and the translations dialog, all of whose writes the
				// endpoints refuse.
				if ($this->canEditInline($user)) {
					$this->initIframe($content);
				} else {
					$this->initContent($content);
				}
			} else {
				// Parent view
				$this->initParent($content);
			}
			return;
		}

		// Read only view
		$this->initContent($content);
	}

	/**
	 * Whether this user may mount the inline editor (`?mode=iframe`).
	 *
	 * `content-update-inline` is documented as needing `content-update`
	 * (`sql/R__page_and_user_permissions.sql`), and both write endpoints
	 * (`Api\Content`, `Api\ContentTranslation`) require the latter: an editor
	 * drawn without it could only fail on save.
	 *
	 * @param  \Sy\Bootstrap\Model\User|object $user
	 * @return bool
	 */
	private function canEditInline($user) {
		return $user->hasPermission('content-update') and $user->hasPermission('content-update-inline');
	}

	/**
	 * Init the iframe view
	 *
	 * @param array $content
	 */
	private function initIframe($content) {
		$this->initContent($content, true);

		$service = \Project\Service\Container::getInstance();
		$lang = $service->lang->getLang();
		$allowlist = ComponentFilter::allowlist('content', EditorConfig::COMPONENT_ALLOWLIST);

		// The translations editor edits the whole site dictionary at once: one
		// row set grouped by language instead of one query per column. The
		// table is global (`t_content_translation`, `(lang, key)`), unlike the
		// per-place dictionary of the place editor (C111).
		$byLang = $service->contentTranslation->dictionaryAll();
		$languages = [];
		foreach (defined('LANGS') ? array_keys(LANGS) : [$lang] as $code) {
			$languages[] = ['code' => $code, 'name' => $this->languageName($code)];
		}

		// The iframe adapter loads the source itself: no `load-url` (D7).
		$editorOptions = EditorConfig::build(
			$this->id,
			$lang,
			$service->user->getCsrfToken(),
			[
				'save'         => Url::build('api', 'content'),
				'csrf'         => Url::build('api', 'csrf'),
				'image_browse' => Url::build('editor', 'content/browse', ['id' => $this->id, 'type' => 'image']),
				'image_upload' => Url::build('editor', 'content/upload', ['id' => $this->id, 'type' => 'image']),
				'file_browse'  => Url::build('editor', 'content/browse', ['id' => $this->id, 'type' => 'file']),
				'file_upload'  => Url::build('editor', 'content/upload', ['id' => $this->id, 'type' => 'file']),
				'translate'    => Url::build('api', 'content-translation'),
				'render'       => Url::build('editor', 'content/render', ['id' => $this->id]),
				'metadata'     => Url::build('editor', 'content/metadata', ['id' => $this->id]),
			],
			[
				'engine'    => EditorAssets::engine(),
				// HugeRTE (Lot 3): the engine derives `base_url` and the theme
				// from this script.
				'editorJs'  => EditorAssets::hugerte(),
				'plugins'   => EditorAssets::plugins(),
			],
			$allowlist,
			$this->translations,
			[
				// One vocabulary for every editor of the framework: these are the
				// engine's `DEFAULT_LABELS`, so a project translates `Key` once and
				// gets the same wording in the CMS, the place editor and any
				// future one. The title alone carries the context.
				'language' => $this->_('Translation in %s', $this->languageName($lang)),
				'key'      => $this->_('Key'),
				'value'    => $this->_('Value'),
				'add'      => $this->_('Insert a translation'),
				// The picker that reuses a stored translation (C111).
				'search'   => $this->_('Search a translation'),
				'existing' => $this->_('Existing translations'),
				// Removal is an explicit button: an emptied field stores nothing.
				'delete'    => $this->_('Delete'),
				'empty'     => $this->_('The value cannot be empty'),
				// Translations editor: the whole grid of the site dictionary.
				'table'     => $this->_('All the translations'),
				'save'      => $this->_('Save'),
				'missing'   => $this->_('Missing only'),
				'newKey'    => $this->_('New key'),
				'duplicate' => $this->_('Duplicate key: %s'),
				'unsaved'   => $this->_('There are unsaved changes'),
				// Saving keeps the grid open, so it confirms and offers a close.
				'saved'     => $this->_('Saved'),
				'close'     => $this->_('Close'),
			],
			null,
			$byLang,
			$languages,
			// Same cookie as `<html data-bs-theme>`: the editor is built with
			// the theme the page is painted on, so its chrome never flashes.
			\Sy\Bootstrap\Lib\Theme::current()
		);
		// `container => false`: `#sy-content` stays in Content.html.
		$this->setComponent('WYSIWYG_EDITOR', new Editor($editorOptions));

		// Iframe adapter
		$js = new \Sy\Component();
		$js->setTemplateFile(__DIR__ . '/Iframe.js');
		$js->setVars([
			'GET_URL' => Url::build('api', 'content', ['id' => $this->id]),
		]);
		$this->addJsCode($js, ['position' => WebComponent::JS_TOP]);
		$this->addCssCode(__DIR__ . '/Iframe.css');
	}

	/**
	 * Init the parent view
	 *
	 * @param array $content
	 */
	private function initParent($content) {
		$this->setVar('IFRAME_URL', Url::build('page', 'content', ['id' => $this->id, 'version' => $this->get('version'), 'mode' => 'iframe', 'ts' => time()]));
		$this->setBlock('CONTENT_BLOCK');
		$this->initToolbar($content);

		// Css
		$this->addCssCode(__DIR__ . '/Parent.css');

		// Ace Collaborative Extensions
		$this->addCssLink('https://cdn.jsdelivr.net/npm/@convergencelabs/ace-collab-ext/dist/css/ace-collab-ext.min.css');
		$this->addJsLink('https://cdn.jsdelivr.net/npm/@convergencelabs/ace-collab-ext/dist/umd/ace-collab-ext.min.js');

		// CRC32 js
		$this->addJsLink('https://cdn.jsdelivr.net/npm/crc-32/crc32.min.js');
	}

	/**
	 * Init toolbar
	 *
	 * @param array $content
	 */
	private function initToolbar($content) {
		$service = \Project\Service\Container::getInstance();
		$user = $service->user->getCurrentUser();
		$version = $this->get('version');

		// Version history
		if ($user->hasPermission('content-history-view')) {
			$this->setBlock('HISTORY_BTN_BLOCK');
			$this->setBlock('HISTORY_MODAL_BLOCK', ['HISTORY_LIST' => new HistoryFeed($this->id)]);
		}

		// Javascript code
		$js = new \Sy\Component();
		$js->setTemplateFile(__DIR__ . '/Parent.js');

		// Code
		if ($user->hasPermission('content-code')) {
			$this->setVars([
				'CODE_FORM'    => new Code($this->id),
				'CODE_FORM_ID' => 'code_form_' . $this->id,
			]);

			$js->setVars([
				'ID'      => $this->id,
				'USER_ID' => $user->id,
				'USER_NAME' => Str::convertName($user->firstname . ' ' . $user->lastname),
				'ROOM_ID' => md5(PROJECT_URL . 'content' . $this->id),
				'GET_URL' => Url::build('api', 'content', ['id' => $this->id, 'version' => $version]),
				'CONFIRM_CODE_CLOSE' => Str::escape($this->_('Code not saved, are you sure to close?')),
			]);
			$js->setBlock('CODE_BLOCK');
			$this->setBlock('CODE_BTN_BLOCK');
			$this->setBlock('CODE_MODAL_BLOCK');
		}

		// Version history restore
		if (!is_null($version)) {
			$this->setBlock('BACK_BTN_BLOCK', ['BACK_URL' => Url::build('page', 'content', ['id' => $this->id])]);

			if ($user->hasPermission('content-history-restore')) {
				$this->setBlock('RESTORE_BTN_BLOCK', ['RESTORE_URL' => Url::build('content', 'restore', ['id' => $this->id, 'version' => $version])]);
			}

			// Compare with the current version button
			$this->setBlock('COMPARE_BTN_BLOCK');
			$this->setBlock('COMPARE_BLOCK', [
				'IFRAME_CURRENT_URL' => Url::build('page', 'content', ['id' => $this->id, 'mode' => 'iframe']),
				'VERSION_DATE'       => $content['updated_at'],
				'LOCALE'             => $service->lang->getLang(),
			]);

			// Add javascript code
			$js->setBlock('COMPARE_BLOCK');
			$this->addJsCode($js, ['position' => WebComponent::JS_TOP]);
			return;
		}

		// Create and duplicate
		if ($user->hasPermission('content-create')) {
			$this->setVar('DUPLICATE_PAGE_FORM', new Create($content['html'], $content['scss'], $content['css'], $content['js']));
			$this->setBlock('DUPLICATE_BTN_BLOCK');
			$this->setBlock('DUPLICATE_MODAL_BLOCK');
			$this->setVar('NEW_PAGE_FORM', new Create());
			$this->setBlock('CREATE_BTN_BLOCK');
			$this->setBlock('CREATE_MODAL_BLOCK');
			$js->setVar('ALIAS_VALIDATION_URL', Url::build('api', ['content', 'valid']));
			$js->setBlock('CREATE_BLOCK');
		}

		// Read all pages
		if ($user->hasPermission('content-read')) {
			$this->setVar('PAGE_FEED', new PageFeed());
			$this->setBlock('ALL_PAGES_MODAL_BLOCK');
			$this->setBlock('READ_BTN_BLOCK');
		}

		// Update inline
		if ($user->hasPermission('content-update-inline')) {
			$js->setBlock('UPDATE_BLOCK');
			$this->setBlock('UPDATE_INLINE_BTN_BLOCK');
		}

		// Update
		if ($user->hasPermission('content-update')) {
			$this->setComponent('UPDATE_PAGE_FORM', new Update($this->id));
			$this->setBlock('UPDATE_BTN_BLOCK');
			$this->setBlock('UPDATE_MODAL_BLOCK');
		}

		// Delete: the first content cannot be deleted
		if ($user->hasPermission('content-delete') and $this->id > 1) {
			$deleteForm = new \Sy\Bootstrap\Component\Form\Crud\Delete('content', ['id' => $this->id]);
			$deleteForm->setAttribute('id', 'delete-' . $this->id);
			$deleteForm->setOption('redirection', Url::build('page', 'content', ['id' => 1]));
			$deleteForm->setOption('confirm', $this->_('Are you sure to delete this page?'));
			$this->setComponent('DELETE_PAGE_FORM', $deleteForm);
			$this->setBlock('DELETE_BTN_BLOCK');
			$js->setVars([
				'DELETE_FORM_ID' => 'delete-' . $this->id,
			]);
			$js->setBlock('DELETE_BLOCK');
		}

		// Add javascript code
		$this->addJsCode($js, ['position' => WebComponent::JS_TOP]);
	}

	/**
	 * Init content html css and js
	 *
	 * @param array $content
	 */
	private function initContent($content, $editMode = false) {
		$allowlist = ComponentFilter::allowlist('content', EditorConfig::COMPONENT_ALLOWLIST);
		// Empty allowlist disables the filter instead of neutralizing every
		// stored component: the CMS content is data-driven.
		$source = $allowlist === [] ? $content['html'] : ComponentFilter::sanitize($content['html'], $allowlist);

		$html = new WebComponent();
		$html->addTranslator(LANG_DIR);
		$html->setTemplateContent($source);

		// Load content translations
		foreach ($this->translations as $key => $value) {
			$html->setVar($key, $value);
		}

		// Add web components in content
		$this->initComponents($html, $source);
		$rendered = Str::convertTemplateSlot(strval($html));
		// Edit mode only: the adapter correlates rendered components by slot id.
		if ($editMode) $rendered = SlotMarker::mark($rendered);
		$this->setVar('HTML', $rendered);
		$this->mergeCss($html);
		$this->mergeJs($html);

		// CSS
		if (!empty($content['css'])) $this->addCssCode($content['css']);

		// JS
		if (!empty($content['js'])) $this->addJsCode($content['js']);
	}

	/**
	 * Find from the html code all the components and set then in the container component
	 *
	 * @param WebComponent $container
	 * @param string $html
	 */
	private function initComponents($container, $html) {
		if (empty($html)) return;
		libxml_use_internal_errors(true);
		$doc = new \DOMDocument();
		$doc->loadHTML($html);
		$xpath = new \DOMXPath($doc);
		$elements = $xpath->query("//*[@data-sycomponent]");

		foreach ($elements as $element) {
			$class = $element->getAttribute('data-sycomponent');
			if (empty($class)) {
				$this->logError('Class not specified');
				continue;
			}
			$slot = $element->nodeValue;
			if (empty($slot)) {
				$this->logError('Slot not specified');
				continue;
			}
			$slot = trim($slot);
			if (strncmp($slot, '{', 1) !== 0 or substr($slot, -1) !== '}') {
				$this->logError('Slot must start with a { and end with a }');
				continue;
			}
			$class = trim($class);
			$slot = trim($slot, '{}');
			if (!class_exists($class)) {
				$this->logError("Class '$class' not found");
				continue;
			}

			// Retrieve arguments from attribute data-sycomponent-args
			try {
				$args = $element->getAttribute('data-sycomponent-args');
				if (!empty($args)) {
					$args = json_decode($args, true);
					$component = new $class(...$args);
				} else {
					$component = new $class();
				}
				$container->setVar($slot, $component);
			} catch (\Error $e) {
				$this->logError($e);
			}
		}
	}

	/**
	 * Retrieve content
	 *
	 * @throws \Sy\Bootstrap\Application\Page\NotFoundException
	 * @return array
	 */
	private function getContent() {
		$service = \Project\Service\Container::getInstance();
		$user = $service->user->getCurrentUser();

		// Content version
		$version = $this->get('version');
		if ($user->hasPermission('content-code') and $this->post('form-id') === 'sy-content-form') {
			// Iframe live preview
			$content = [
				'id'          => $this->id,
				'title'       => 'Preview page',
				'description' => 'Preview page',
				'html'        => Code::checkHtml($this->post('html')),
				'css'         => Code::compileScss($this->post('css', '')),
				'js'          => $this->post('js', ''),
			];
		} elseif (!is_null($version) and $user->hasPermission('content-history-view')) {
			// History view
			$content = $service->contentHistory->retrieve(['id' => $this->id, 'crc32' => $version]);
		} else {
			$condition = ['id' => $this->id];
			if (!$user->hasPermission('content-read')) {
				$condition['visibility'] = ['public', 'protected'];
			}
			$content = $service->content->retrieve($condition);
		}

		// Content not found
		if (empty($content)) {
			throw new \Sy\Bootstrap\Application\Page\NotFoundException();
		}

		return $content;
	}

	/**
	 * Name of a language, as the project declares it in `LANGS`.
	 *
	 * `LANGS` is an HTML fragment (`Fran&ccedil;ais`), like the project
	 * dictionary: the label it ends up in is decoded by `Cms\EditorConfig`,
	 * because the HugeRTE dialog displays text, not HTML.
	 *
	 * @param  string $lang
	 * @return string
	 */
	private function languageName($lang) {
		if (defined('LANGS') and isset(LANGS[$lang])) return LANGS[$lang];
		return strtoupper($lang);
	}

}