<?php
namespace Sy\Test\Application\Api;

use PHPUnit\Framework\TestCase;
use Sy\Bootstrap\Application\Api\ContentTranslation;

/**
 * Contract of the CMS translation endpoint.
 *
 * The runtime behaviour needs the project container, a permission and a
 * database, so the unit tests pin the shape of the code: the class, its
 * actions, and the removal-on-empty contract the dialog relies on.
 */
class ContentTranslationTest extends TestCase {

	private static $source;

	private function source(): string {
		if (!isset(self::$source)) {
			self::$source = file_get_contents((new \ReflectionClass(ContentTranslation::class))->getFileName());
		}
		return self::$source;
	}

	private function methodBody(string $method): string {
		$source = $this->source();
		$start  = strpos($source, 'function ' . $method . '(');
		$this->assertNotFalse($start, "Method $method() not found");

		$next = strpos($source, "\n\tpublic function ", $start + 1);
		$end  = $next === false ? strlen($source) : $next;

		return substr($source, $start, $end - $start);
	}

	public function testClassExposesTheTwoVerbs() {
		foreach (['security', 'getAction', 'postAction'] as $method) {
			$this->assertTrue(
				method_exists(ContentTranslation::class, $method),
				"Api\\ContentTranslation::$method() is missing"
			);
		}
	}

	public function testSecurityRequiresContentUpdate() {
		$body = $this->methodBody('security');

		$this->assertStringContainsString("hasPermission('content-update')", $body);
		$this->assertStringContainsString('ForbiddenException', $body);
	}

	public function testAnEmptyValueRemovesTheTranslation() {
		$body = $this->methodBody('postAction');

		// `(lang, key)` is the primary key: an empty value is the absence of a
		// translation, not a translation of the empty string.
		$remove = strpos($body, "if (\$value === '')");
		$this->assertNotFalse($remove, 'postAction does not branch on an empty value');
		$this->assertNotFalse(strpos($body, '->remove('), 'postAction does not remove the row');
		$this->assertNotFalse(strpos($body, '->save('), 'postAction does not store the value');

		// The old contract wrote the empty string through a bare upsert.
		$this->assertStringNotContainsString('->change(', $body);
		$this->assertLessThan(strpos($body, '->save('), $remove, 'the empty branch must come first');
	}

	public function testTheWriteCarriesTheCsrfToken() {
		$body = $this->methodBody('postAction');

		// Same rule as `Api\Content`: an endpoint that deletes rows must not
		// rest on the session cookie alone.
		$this->assertStringContainsString("\$csrf  = \$this->post('csrf');", $body);
		$this->assertStringContainsString('$csrf !== $service->user->getCsrfToken()', $body);
		// A stale token is answered with a fresh one, which the dialog adopts
		// and retries: without it, the author would get an error instead.
		$this->assertStringContainsString("'csrf'    => \$service->user->getCsrfToken()", $body);
	}

	public function testAKeyIsTrimmedAndAnEmptyOneRefused() {
		$body = $this->methodBody('postAction');

		$this->assertStringContainsString('trim($key) === \'\'', $body);
		$this->assertStringContainsString('$key = trim($key);', $body);
	}

	public function testTheLanguageKeepsItsGuard() {
		$body = $this->methodBody('postAction');

		// `t_content_translation.lang` is a NOT NULL varchar(3).
		$this->assertStringContainsString("preg_match('/^[a-z]{2,3}$/', \$lang)", $body);
		$this->assertStringContainsString('$lang = $service->lang->getLang();', $body);
	}

	public function testGetActionFallsBackToTheKey() {
		$body = $this->methodBody('getAction');

		// An untranslated key prints itself in the editor.
		$this->assertStringContainsString("'value'  => \$key", $body);
		$this->assertStringContainsString("retrieve(['lang' => \$lang, 'key' => \$key])", $body);
	}

}
