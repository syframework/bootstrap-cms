<?php
namespace Sy\Test\Component\Cms;

use PHPUnit\Framework\TestCase;
use Sy\Bootstrap\Component\Cms\EditorConfig;
use Sy\Bootstrap\Wysiwyg\Preset\Bootstrap5;

class EditorConfigTest extends TestCase {

	private function build(array $overrides = []) {
		return EditorConfig::build(
			7,
			'fr',
			'token',
			$overrides['urls'] ?? [
				'save'         => '/api/content',
				'csrf'         => '/api/csrf',
				'image_browse' => '/editor/content/browse?type=image',
				'image_upload' => '/editor/content/upload?type=image',
				'file_browse'  => '/editor/content/browse?type=file',
				'file_upload'  => '/editor/content/upload?type=file',
				'translate'    => '/api/content-translation',
			],
			$overrides['assets'] ?? [
				'engine'   => '/assets/js/wysiwyg.js',
				'editorJs' => '/hugerte.min.js',
				'plugins'  => '/assets/js/plugins',
			],
			$overrides['allowlist'] ?? [],
			$overrides['translations'] ?? ['hello' => 'bonjour'],
			$overrides['labels'] ?? ['language' => 'Langue', 'key' => 'Clé', 'value' => 'Valeur', 'add' => 'Ajouter'],
			$overrides['uiLang'] ?? null,
			$overrides['translationsByLang'] ?? [],
			$overrides['languages'] ?? [],
			$overrides['theme'] ?? null
		);
	}

	public function testContainerAndElement() {
		$config = $this->build();

		$this->assertSame('sy-content', $config['element-id']);
		$this->assertFalse($config['container']);
		$this->assertTrue($config['editable']);
		$this->assertSame('inline', $config['mode']);
	}

	public function testAdapterOwnsTheLoad() {
		$config = $this->build();

		// D7: the CMS adapter loads the source itself, the engine never GETs.
		$this->assertArrayNotHasKey('load-url', $config);
		$this->assertSame('/api/content', $config['save-url']);
		$this->assertSame(['id' => 7], $config['save-data']);
	}

	public function testCsrfAndGuard() {
		$config = $this->build();

		$this->assertSame('token', $config['csrf']);
		$this->assertSame('/api/csrf', $config['csrf-url']);
		$this->assertSame(1200, $config['csrf-refresh']);
		$this->assertFalse($config['guard-unload']);
		$this->assertSame(0, $config['autosave']['interval']);
		$this->assertTrue($config['autosave']['on-blur']);
		$this->assertFalse($config['autosave']['on-dialog-close']);
	}

	public function testTheSchemaIsANativeHugerteKey() {
		$config = $this->build();

		$this->assertArrayNotHasKey('allowed-content', $config);
		$this->assertSame(EditorConfig::VALID_ELEMENTS, $config['config']['valid_elements']);
		$this->assertSame(['span', 'i'], $config['preserve-empty']);
	}

	public function testPresentationIsEngineSide() {
		$config = $this->build();

		$this->assertSame('img-fluid', $config['image-class']);
		$this->assertTrue($config['blocks-indent']);
		$this->assertArrayNotHasKey('image-strip-style', $config);
	}

	/** Same ergonomics as the article editor (shared `Bootstrap5` preset). */
	public function testInsertionAffordancesAndImageClasses() {
		$config = $this->build();

		$this->assertTrue($config['insert-line']);
		$this->assertSame('wrap', $config['toolbar-mode']);
		$this->assertSame(Bootstrap5::ALIGN_CLASSES, $config['align-classes']);
		$this->assertSame(Bootstrap5::IMAGE_CLASSES, $config['image-classes']);
		$this->assertSame(Bootstrap5::SPACING, $config['spacing']);
		$this->assertSame(Bootstrap5::LINK_CLASSES, $config['link-classes']);
		$this->assertSame('rounded shadow', $config['image-classes'][3]['class']);
	}

	public function testPluginsAndFixedToolbar() {
		$config = $this->build();

		// Lot 3: `syplugins` carries the locks and the translation widget, the
		// CKEditor plugins (`sharedspace`, `sywidget`) no longer exist.
		$this->assertContains('sytranslate', $config['extra-plugins']);
		$this->assertContains('creatediv', $config['extra-plugins']);
		$this->assertNotContains('sharedspace', $config['extra-plugins']);
		$this->assertNotContains('sywidget', $config['extra-plugins']);
		$this->assertNotContains('sycomponent', $config['extra-plugins']);
		$this->assertSame('hugerte', $config['driver']);
		$this->assertArrayNotHasKey('remove-plugins', $config);
		$this->assertArrayNotHasKey('sharedSpaces', $config['config']);
		$this->assertSame('#sy-page-topbar', $config['config']['fixed_toolbar_container']);
		$this->assertStringContainsString('sytranslate', $config['config']['toolbar']);
		$this->assertStringContainsString('save', $config['config']['toolbar']);
		$this->assertStringContainsString('styles blocks', $config['config']['toolbar']);
		$this->assertStringNotContainsString('visualblocks', $config['config']['toolbar']);
		$this->assertStringNotContainsString('code', $config['config']['toolbar']);
		$this->assertStringNotContainsString('Sourcedialog', $config['config']['toolbar']);
	}

	public function testSycomponentOnlyWithAnAllowlist() {
		$config = $this->build(['allowlist' => ['Project\\Component\\Cms\\Widget']]);

		$this->assertContains('sycomponent', $config['extra-plugins']);
		$this->assertTrue($config['components']['enabled']);
		$this->assertSame(['Project\\Component\\Cms\\Widget'], $config['components']['allowlist']);
	}

	public function testEmptyAllowlistDisablesTheFilter() {
		$config = $this->build();

		$this->assertFalse($config['components']['enabled']);
		$this->assertSame([], $config['components']['allowlist']);
	}

	public function testComponentPreviewUsesTheRenderEndpoint() {
		$allowlist = ['Project\\Component\\Map'];

		// Without a render URL the widget keeps its "save to render" mask.
		$config = $this->build(['allowlist' => $allowlist]);
		$this->assertSame($allowlist, $config['components']['allowlist']);
		$this->assertNull($config['components']['render-url']);

		// With one, the widget posts `component` + `args` after an insertion or
		// an edit; the endpoint is shared through Editor\Render (wysiwyg 1.9).
		$config = $this->build([
			'allowlist' => $allowlist,
			'urls'      => [
				'save'         => '/api/content',
				'csrf'         => '/api/csrf',
				'image_browse' => '/editor/content/browse?type=image',
				'image_upload' => '/editor/content/upload?type=image',
				'file_browse'  => '/editor/content/browse?type=file',
				'file_upload'  => '/editor/content/upload?type=file',
				'translate'    => '/api/content-translation',
				'render'       => '/editor/content/render?id=7',
				'metadata'     => '/editor/content/metadata?id=7',
			],
		]);
		$this->assertSame('/editor/content/render?id=7', $config['components']['render-url']);
		// wysiwyg 1.10: the catalogue is fetched from the endpoint, so the
		// editor does not embed `components.metadata` any more.
		$this->assertSame('/editor/content/metadata?id=7', $config['components']['metadata-url']);
		$this->assertFalse($config['components']['strict']);
		$this->assertArrayNotHasKey('metadata', $config['components']);
	}

	public function testTranslationOptions() {
		$config = $this->build();

		$this->assertSame(['hello' => 'bonjour'], $config['translations']);
		$this->assertSame('/api/content-translation', $config['translate-url']);
		$this->assertSame('fr', $config['translate-lang']);
		$this->assertSame('Clé', $config['translate-labels']['key']);
	}

	public function testTheThemeIsForwardedWhenTheProjectNamesOne() {
		// HugeRTE reads `skin` once, at init: the project resolves its cookie
		// server side and hands the value over, `auto` included.
		$this->assertNull($this->build()['theme']);
		$this->assertSame('dark', $this->build(['theme' => 'dark'])['theme']);
	}

	public function testTheDialogMayDelete() {
		$config = $this->build();

		// `Api\ContentTranslation` reads `value === ''` as a removal, so the
		// dialog offers Delete and refuses an emptied field.
		$this->assertTrue($config['translate-delete']);
	}

	public function testEveryLanguageIsForwardedToTheGrid() {
		$config = $this->build([
			'translationsByLang' => [
				'fr' => ['hello' => 'bonjour'],
				'en' => ['hello' => 'hello'],
			],
			'languages' => [
				['code' => 'fr', 'name' => 'Français'],
				['code' => 'en', 'name' => 'English'],
			],
		]);

		$this->assertSame([
			'fr' => ['hello' => 'bonjour'],
			'en' => ['hello' => 'hello'],
		], $config['translate-values']);
		$this->assertSame([
			['code' => 'fr', 'name' => 'Français'],
			['code' => 'en', 'name' => 'English'],
		], $config['translate-languages']);
	}

	public function testNoLanguageKeepsTheDialogOnOneField() {
		$config = $this->build();

		// Both are optional in the engine: an empty map means "no grid".
		$this->assertSame([], $config['translate-values']);
		$this->assertSame([], $config['translate-languages']);
	}

	public function testLabelsAndLanguageNamesLeaveTheHtmlContext() {
		$config = $this->build([
			'labels' => ['key' => 'Cl&eacute;', 'value' => 'Valeur'],
			'languages' => [
				['code' => 'es', 'name' => 'Espa&ntilde;ol'],
			],
		]);

		// The HugeRTE dialog prints text: an entity would reach the author
		// verbatim (the `&eacute;` the place editor used to show).
		$this->assertSame('Clé', $config['translate-labels']['key']);
		$this->assertSame('Valeur', $config['translate-labels']['value']);
		$this->assertSame('Español', $config['translate-languages'][0]['name']);
		$this->assertSame('es', $config['translate-languages'][0]['code']);
	}

	public function testTheTopbarHostsTheToolbar() {
		$template = file_get_contents(__DIR__ . '/../../../src/Component/Cms/Content.html');

		// The `fixed_toolbar_container` target belongs to the CMS template.
		$this->assertStringContainsString('<div id="sy-page-topbar"></div>', $template);
		// HugeRTE has no bottom bar: the old sharedspace target is gone.
		$this->assertStringNotContainsString('sy-page-bottombar', $template);

		$css = file_get_contents(__DIR__ . '/../../../src/Component/Cms/Iframe.css');
		$this->assertStringContainsString('#sy-page-topbar', $css);
		// An `overflow` declaration on the container shifts every HugeRTE
		// dropdown (the comment above the rule names the rule, not the value).
		$this->assertStringNotContainsString('overflow:', $css);
		// No CKEditor leftover in the iframe stylesheet.
		$this->assertStringNotContainsString('cke_', $css);
	}

	public function testNoTemplates() {
		$config = $this->build();

		// D25: CMS ships no CKEditor templates; a project can opt in.
		$this->assertArrayNotHasKey('templates', $config);
		$this->assertArrayNotHasKey('templates-files', $config);
	}

	public function testUiLanguageIsSeparateFromTheContentLanguage() {
		$config = $this->build(['uiLang' => 'en']);

		$this->assertSame('en', $config['config']['language']);
		$this->assertSame('fr', $config['translate-lang']);
	}

}
