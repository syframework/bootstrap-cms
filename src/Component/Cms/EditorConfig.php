<?php
namespace Sy\Bootstrap\Component\Cms;

use Sy\Bootstrap\Wysiwyg\Preset\Bootstrap5;

/**
 * HugeRTE configuration for the CMS iframe editor (Lot 3).
 *
 * The iframe adapter owns the source loading (no `load-url`): it fetches the
 * source, restores the rendered components and then starts the engine. The
 * editor element `#sy-content` stays in `Content.html` (`container => false`).
 *
 * `styles` is false: HTML written through the editor is sanitized on save, so
 * a style offered by the editor would be silently dropped. Alignment and
 * presentation are class-based (`align-classes`, `image-class`), applied by the
 * engine.
 *
 * The toolbar is not floating: `fixed_toolbar_container` mounts it in
 * `#sy-page-topbar`, the draggable bar of the CMS iframe. That element must
 * never get `overflow` or a fixed height: HugeRTE positions the dialog and
 * dropdown sinks from it, and any clipping shifts them.
 */
class EditorConfig {

	/**
	 * Component classes the CMS authorizes by default.
	 *
	 * Empty on purpose: the CMS content is data-driven and the framework owns
	 * no CMS component class, so a project declares its own through
	 * `WYSIWYG_COMPONENT_ALLOWLIST['content']`. An empty list disables the
	 * filter instead of neutralizing every stored component.
	 */
	public const COMPONENT_ALLOWLIST = [];

	/** Draggable toolbar container of the CMS iframe. */
	public const TOPBAR_ID = 'sy-page-topbar';

	/** HugeRTE plugins the CMS toolbar needs (CDN build). */
	// No `hr`: HugeRTE 1.0.15 ships no such plugin (`plugins/hr` answers 404 on
	// the CDN): the button would be dead and the console would log a failure.
	// No `code` / `visualblocks` either: the insertion frame and the hover ring
	// show the block structure, and the dialogs do the rest. A project that
	// wants the source view back adds `code` to its own `extra-plugins`.
	public const PLUGINS = 'image link lists media save searchreplace table';

	/**
	 * HugeRTE schema: every element and every attribute, no restriction.
	 *
	 * The security boundary is `HtmlSanitizer` on write, not the editor.
	 */
	public const VALID_ELEMENTS = '*[*]';

	/**
	 * @param int|string  $id
	 * @param string      $lang            Content language
	 * @param string      $csrf
	 * @param array       $urls            save, csrf, image_browse, image_upload, file_browse, file_upload, translate, render, metadata
	 * @param array       $assets          engine, editorJs, plugins
	 * @param array       $componentAllowlist
	 * @param array       $translations    key => value map for the sytranslate widget
	 * @param array       $labels          language, key, value, add, search, existing, delete,
	 *                                     empty, table, save, missing, newKey, duplicate, unsaved,
	 *                                     saved, close (sytranslate UI)
	 * @param string|null $uiLang          Editor UI language (defaults to the content language)
	 * @param array       $translationsByLang lang => [key => value], the whole site dictionary the
	 *                                        translations editor edits (empty = no grid)
	 * @param array       $languages       [{code, name}] offered by the translations editor
	 *                                     (empty = dialog on one language only)
	 * @param string|null $theme           light, dark or auto; null keeps the engine default
	 * @return array
	 */
	public static function build(
		$id,
		$lang,
		$csrf,
		array $urls,
		array $assets,
		array $componentAllowlist = [],
		array $translations = [],
		array $labels = [],
		$uiLang = null,
		array $translationsByLang = [],
		array $languages = [],
		$theme = null
	) {
		// `syplugins` carries the locks (`data-sylock`), the translation widget,
		// the component dialog and the `<div>` wrapper.
		$extraPlugins = ['creatediv', 'sytranslate'];
		$insertItems  = ['image', 'table', 'media', 'sytranslate'];
		if ($componentAllowlist !== []) {
			$extraPlugins[] = 'sycomponent';
			array_unshift($insertItems, 'sycomponent');
		}

		return [
			'element-id'  => 'sy-content',
			'mode'        => 'inline',
			'driver'      => 'hugerte',
			'container'   => false,
			'editable'    => true,
			'content'     => '',
			'save-url'    => $urls['save'],
			'save-data'   => ['id' => $id],
			'csrf'        => $csrf,
			'csrf-url'    => $urls['csrf'],
			'csrf-refresh' => 1200,
			'upload'      => [
				'image' => [
					'browse' => $urls['image_browse'],
					'upload' => $urls['image_upload'],
					'mode'   => 'ajax',
					'window' => ['width' => 400, 'height' => 400],
				],
				'file' => [
					'browse' => $urls['file_browse'],
					'upload' => $urls['file_upload'],
					'mode'   => 'ajax',
					'window' => ['width' => 400, 'height' => 400],
				],
			],
			'preserve-empty'  => ['span', 'i'],
			// Presentation: the engine owns it, not the Iframe.js handler.
			'image-class'     => 'img-fluid',
			'blocks-indent'   => true,
			'align-classes'   => Bootstrap5::ALIGN_CLASSES,
			// Dialogue « Espacement » (marges et paddings Bootstrap).
			'spacing'         => Bootstrap5::SPACING,
			// Same image classes as the article and Place editors.
			'image-classes'   => Bootstrap5::IMAGE_CLASSES,
			'link-classes'   => Bootstrap5::LINK_CLASSES,
			// Selection frame, "+" on both edges and the one level up button.
			'insert-line'     => true,
			// The CMS bar is narrow: extra rows instead of a floating `…`.
			'toolbar-mode'    => 'wrap',
			'normalize-empty-blocks' => true,
			'extra-plugins'   => $extraPlugins,
			'components'      => [
				'enabled'      => $componentAllowlist !== [],
				'allowlist'    => $componentAllowlist,
				// Preview and catalogue endpoints shared by the consumers
				// (`Editor\Content`).
				'render-url'   => $urls['render'] ?? null,
				'metadata-url' => $urls['metadata'] ?? null,
				// Opt-in: a project that wants failures to be visible.
				'strict'       => defined('WYSIWYG_COMPONENT_STRICT') && WYSIWYG_COMPONENT_STRICT,
			],
			'translations'    => $translations,
			'translate-url'   => $urls['translate'] ?? null,
			'translate-lang'  => $lang,
			// `Api\ContentTranslation` reads `value === ''` as a removal, so the
			// dialog may offer Delete and refuses an emptied field.
			'translate-delete' => true,
			// The whole dictionary, one row set: the translations editor draws
			// one column per language and needs every language at once.
			'translate-values' => $translationsByLang,
			// Labels and language names leave the HTML context here: the project
			// dictionary and `LANGS` are HTML fragments (`Cl&eacute;`,
			// `Espa&ntilde;ol`) while the HugeRTE dialog renders them as text
			// and would print the entity verbatim.
			'translate-labels' => self::decode($labels),
			'translate-languages' => self::decode($languages),
			'config'          => [
				'language'        => $uiLang ?: $lang,
				// Accents stay as typed: the save path sanitizes HTML, it does
				// not re-encode entities.
				'entity_encoding' => 'raw',
				// The editor keeps what the author inserts; `HtmlSanitizer`
				// is the security boundary, on write.
				'valid_elements'  => self::VALID_ELEMENTS,
				'menubar'         => false,
				'statusbar'       => false,
				'plugins'         => self::PLUGINS,
				'toolbar'         => self::toolbar($insertItems),
				// The CMS bar is a draggable element of the iframe: HugeRTE
				// mounts the toolbar inside it (`inline` mode only).
				'fixed_toolbar_container' => '#' . self::TOPBAR_ID,
				'block_formats'   => 'Paragraphe=p;Titre 1=h1;Titre 2=h2;Titre 3=h3;Titre 4=h4;Titre 5=h5;Titre 6=h6;Bloc=div',
				'style_formats'   => [
					['title' => 'Chapô', 'selector' => 'p', 'classes' => 'lead'],
					['title' => 'Petit texte', 'selector' => 'p,div,span', 'classes' => 'small'],
					['title' => 'Texte atténué', 'selector' => 'p,div,span', 'classes' => 'text-muted'],
					['title' => 'Mise en avant', 'selector' => 'p,div', 'classes' => 'alert alert-info'],
				],
				'paste_data_images'  => false,
				'browser_spellcheck' => true,
			],
			'autosave'     => ['interval' => 0, 'on-blur' => true, 'on-dialog-close' => false],
			'guard-unload' => false,
			// UI theme of the editor chrome, resolved by the project from its
			// own cookie: HugeRTE reads `skin` once, at init. The content of the
			// CMS is painted by the project, so only the chrome is ours.
			'theme'        => $theme,
			'assets'       => [
				'engine'    => $assets['engine'],
				// HugeRTE (Lot 3): the engine derives `base_url` and the theme
				// from this script.
				'editor-js' => $assets['editorJs'],
				'plugins'   => $assets['plugins'],
			],
		];
	}

	/**
	 * Decode an HTML fragment dictionary (`Cl&eacute;` => `Clé`).
	 *
	 * Labels and language names are HTML in their source (`LANG_DIR`, `LANGS`)
	 * and text in the HugeRTE dialog: without this boundary the entity reaches
	 * the author verbatim.
	 *
	 * @param  mixed $value string, or array of strings at any depth
	 * @return mixed
	 */
	private static function decode($value) {
		if (is_array($value)) {
			return array_map([self::class, 'decode'], $value);
		}
		return is_string($value) ? html_entity_decode($value, ENT_QUOTES, 'UTF-8') : $value;
	}

	/**
	 * HugeRTE toolbar: `|` separates groups.
	 *
	 * @param string[] $insert
	 * @return string
	 */
	private static function toolbar(array $insert) {
		return implode(' | ', [
			'save',
			'undo redo',
			'searchreplace',
			'bold italic underline strikethrough',
			'numlist bullist',
			'alignleft aligncenter alignright alignjustify syspacing',
			'link unlink',
			implode(' ', array_merge($insert, ['creatediv'])),
			// `styles` porte les `style_formats` du thème (Chapô, Mise en
			// avant…), `blocks` les formats de bloc : les deux sélecteurs,
			// comme dans l'article et Place.
			'styles blocks',
		]);
	}

}
