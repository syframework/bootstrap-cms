<?php
namespace Sy\Test\Component\Cms;

use PHPUnit\Framework\TestCase;
use Sy\Bootstrap\Component\Cms\Content;

/**
 * Who may mount the inline editor.
 *
 * The iframe view is the editor itself, and it is addressable directly:
 * checking the same permissions as the button that leads there is what keeps a
 * read-only role from being handed a surface whose writes the endpoints refuse.
 */
class ContentTest extends TestCase {

	/**
	 * @param string[] $permissions
	 * @return object
	 */
	private function user(array $permissions) {
		return new class($permissions) {

			private $permissions;

			public function __construct(array $permissions) {
				$this->permissions = $permissions;
			}

			public function hasPermission($permission) {
				return in_array($permission, $this->permissions, true);
			}

			public function hasPermissionAmong(array $permissions) {
				return array_intersect($permissions, $this->permissions) !== [];
			}

		};
	}

	private function canEditInline($permissions): bool {
		$method = new \ReflectionMethod(Content::class, 'canEditInline');
		$content = (new \ReflectionClass(Content::class))->newInstanceWithoutConstructor();

		return (bool) $method->invoke($content, $this->user($permissions));
	}

	public function testInlineEditorNeedsBothPermissions() {
		$this->assertTrue($this->canEditInline(['content-update', 'content-update-inline']));
	}

	public function testInlineEditorIsRefusedWithoutTheUpdatePermission() {
		// `content-update-inline` is documented as needing `content-update`
		// (`sql/R__page_and_user_permissions.sql`) and both write endpoints
		// require the latter.
		$this->assertFalse($this->canEditInline(['content-update-inline']));
	}

	public function testInlineEditorIsRefusedWithoutTheInlinePermission() {
		$this->assertFalse($this->canEditInline(['content-update']));
	}

	public function testOtherContentPermissionsDoNotOpenTheEditor() {
		// A read-only or history role used to get the whole editing surface by
		// requesting `?mode=iframe` directly.
		$this->assertFalse($this->canEditInline(['content-history-view']));
		$this->assertFalse($this->canEditInline(['content-create']));
		$this->assertFalse($this->canEditInline(['content-code']));
		$this->assertFalse($this->canEditInline([]));
	}

}
