<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller\Component;

use App\Controller\Component\RegistryAuthComponent;
use App\Test\Support\TestApiUserFactory;
use App\Test\Support\TestCoFactory;
use Cake\Controller\ComponentRegistry;
use Cake\Controller\Controller;
use Cake\Core\Configure;
use Cake\Datasource\Exception\RecordNotFoundException;
use Cake\Event\Event;
use Cake\Http\Exception\ForbiddenException;
use Cake\Http\Exception\UnauthorizedException;
use Cake\Http\Response;
use Cake\Http\ServerRequest;
use Cake\Http\Session;
use Cake\Routing\Router;
use Cake\TestSuite\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use Psr\Http\Message\UriInterface;

final class RegistryAuthComponentTest extends TestCase
{
  protected ?Controller $controller = null;
  protected ?TestRegistryAuthComponent $component = null;

  /**
   * Set up test dependencies and configurations.
   * Initializes request, session, controller, and component objects, ensuring
   * predictable superglobals for tests.
   */
  protected function setUp(): void
  {
    parent::setUp();

    Router::reload();
    Configure::write('debug', false);

    ServerRequest::addDetector('restful', static function (ServerRequest $request): bool {
      $accept = (string)$request->getEnv('HTTP_ACCEPT');
      if (stripos($accept, 'application/json') !== false) {
        return true;
      }

      $ext = (string)$request->getParam('_ext');
      return strtolower($ext) === 'json';
    });

    $request = new ServerRequest([
      'url' => '/test/index',
      'params' => [
        'controller' => 'Test',
        'action' => 'index',
        'pass' => [],
      ],
    ]);

    $session = new Session();
    $request = $request->withAttribute('session', $session);

    $this->controller = new TestController($request);
    $registry = new ComponentRegistry($this->controller);

    $this->component = new TestRegistryAuthComponent($registry, [
      'apiUser' => false,
    ]);

    $this->controller->setComponentUnderTest($this->component);

    // Ensure the superglobals used by API auth are predictable
    $_SERVER['REMOTE_ADDR'] = '127.0.0.1';
    unset($_SERVER['PHP_AUTH_USER'], $_SERVER['PHP_AUTH_PW']);
  }

  /**
   * Clean up after each test.
   * Unsets global variables and resets component and controller objects.
   */
  protected function tearDown(): void
  {
    unset($_SERVER['REMOTE_ADDR'], $_SERVER['PHP_AUTH_USER'], $_SERVER['PHP_AUTH_PW']);

    $this->component = null;
    $this->controller = null;

    parent::tearDown();
  }

  /**
   * Test the 'open' auth mode.
   * Verifies that when the auth mode is set to 'open', authentication is skipped
   * and the event returns true.
   */
  public function testBeforeFilterWillHandleAuthOpenReturnsTrueAndSkipsAuth(): void
  {
    $this->controller->willHandleAuthMode = 'open';

    $event = new Event('Controller.initialize', $this->controller);

    $this->component->beforeFilter($event);

    $this->assertTrue($event->getResult());
  }

  /**
   * Test the 'yes' auth mode.
   * Verifies that when the auth mode is set to 'yes', authentication is skipped
   * and the event returns true.
   */
  public function testBeforeFilterWillHandleAuthYesReturnsTrueAndSkipsAuth(): void
  {
    $this->controller->willHandleAuthMode = 'yes';

    $event = new Event('Controller.initialize', $this->controller);

    $this->component->beforeFilter($event);

    $this->assertTrue($event->getResult());
  }

  /**
   * Test the 'notauth' auth mode.
   * Verifies that when the auth mode is set to 'notauth', a ForbiddenException is thrown.
   */
  public function testBeforeFilterWillHandleAuthNotauthThrowsForbidden(): void
  {
    $this->controller->willHandleAuthMode = 'notauth';

    $event = new Event('Controller.initialize', $this->controller);

    $this->expectException(ForbiddenException::class);
    $this->component->beforeFilter($event);
  }

  /**
   * Test unknown auth modes.
   * Ensures that invalid or unknown authentication modes throw an InvalidArgumentException.
   */
  #[DataProvider('willHandleAuthUnknownModeProvider')]
  public function testBeforeFilterWillHandleAuthUnknownModeThrowsInvalidArgument(string $mode): void
  {
    $this->controller->willHandleAuthMode = $mode;

    $event = new Event('Controller.initialize', $this->controller);

    $this->expectException(\InvalidArgumentException::class);
    $this->component->beforeFilter($event);
  }

  public static function willHandleAuthUnknownModeProvider(): array
  {
    return [
      'garbage' => ['garbage'],
      'empty-string' => [''],
      'mixed-case' => ['AuthZ'],
    ];
  }

  /**
   * Test missing PHP_AUTH_API headers.
   * Verifies that API requests without authentication credentials result in an UnauthorizedException.
   */
  public function testBeforeFilterApiMissingPhpAuthThrowsUnauthorized(): void
  {
    $this->component->setConfig('apiUser', true);

    $event = new Event('Controller.initialize', $this->controller);

    // authenticateApiUser() will throw InvalidArgumentException, which beforeFilter obfuscates to UnauthorizedException
    $this->expectException(UnauthorizedException::class);
    $this->component->beforeFilter($event);
  }

  /**
   * Test successful API authentication and permissions.
   * Verifies that valid API user authentication and permission checking sets the expected results.
   */
  public function testBeforeFilterApiAuthOkAndPermissionOkSetsResultTrue(): void
  {
    $this->component->setConfig('apiUser', true);

    $_SERVER['PHP_AUTH_USER'] = 'apiuser';
    $_SERVER['PHP_AUTH_PW'] = 'secret';

    $this->component->apiAuthWillSucceed = true;
    $this->component->permissionForAction = true;

    $event = new Event('Controller.initialize', $this->controller);
    $this->component->beforeFilter($event);

    $this->assertTrue($event->getResult());
    $this->assertSame('apiuser', $this->component->getAuthenticatedUser());
    $this->assertTrue($this->component->isApiUser());
  }

  /**
   * Test API authentication with denied permissions.
   * Ensures that valid API authentication with denied permissions results in an UnauthorizedException.
   */
  public function testBeforeFilterApiAuthOkButPermissionDeniedThrowsUnauthorized(): void
  {
    $this->component->setConfig('apiUser', true);

    $_SERVER['PHP_AUTH_USER'] = 'apiuser';
    $_SERVER['PHP_AUTH_PW'] = 'secret';

    $this->component->apiAuthWillSucceed = true;
    $this->component->permissionForAction = false;

    $event = new Event('Controller.initialize', $this->controller);

    // Permission denied path throws ForbiddenException, but catch-all converts it to UnauthorizedException(auth.api.failed)
    $this->expectException(UnauthorizedException::class);
    $this->component->beforeFilter($event);
  }

  /**
   * Test API RecordNotFoundException behavior for privileged API users.
   * Privileged API users should see the original RecordNotFoundException.
   */
  public function testBeforeFilterApiRecordNotFoundPrivilegedRethrowsRecordNotFound(): void
  {
    $this->component->setConfig('apiUser', true);

    $this->component->apiAuthWillSucceed = true;
    $this->component->throwRecordNotFoundOnPermissionCheck = true;

    $api = TestApiUserFactory::ensurePrivilegedApiUserExists(
      coId: 1,
      username: 'test-api-priv',
      withFreshApiKey: false,
      privileged: true,
    );

    $_SERVER['PHP_AUTH_USER'] = (string)$api['username'];
    $_SERVER['PHP_AUTH_PW'] = 'secret';

    $event = new Event('Controller.initialize', $this->controller);

    $this->expectException(RecordNotFoundException::class);
    $this->component->beforeFilter($event);
  }

  /**
   * Test API RecordNotFoundException behavior for non-privileged API users.
   * Non-privileged API users should receive an UnauthorizedException.
   */
  public function testBeforeFilterApiRecordNotFoundNonPrivilegedBecomesUnauthorized(): void
  {
    $this->component->setConfig('apiUser', true);

    $this->component->apiAuthWillSucceed = true;
    $this->component->throwRecordNotFoundOnPermissionCheck = true;

    // Must not be the COmanage CO, otherwise getUserPrivilege() returns true by design.
    $coId = TestCoFactory::ensureTestCoExists();

    $api = TestApiUserFactory::ensurePrivilegedApiUserExists(
      coId: $coId,
      username: 'test-api-unpriv',
      withFreshApiKey: false,
      privileged: false,
    );

    $_SERVER['PHP_AUTH_USER'] = (string)$api['username'];
    $_SERVER['PHP_AUTH_PW'] = 'secret';

    $event = new Event('Controller.initialize', $this->controller);

    $this->expectException(UnauthorizedException::class);
    $this->component->beforeFilter($event);
  }

  /**
   * Test web session user authentication with valid permissions.
   * Verifies that authenticated session users with appropriate permissions produce expected results.
   */
  public function testBeforeFilterWebWithSessionUserAndPermissionOkSetsResultTrueAndVvUser(): void
  {
    $this->component->setConfig('apiUser', false);

    $this->component->permissionForAction = true;

    $this->controller->getRequest()
      ->getSession()
      ->write('Auth', ['external' => ['user' => 'webuser']]);

    $event = new Event('Controller.initialize', $this->controller);
    $this->component->beforeFilter($event);

    $this->assertTrue($event->getResult());
    $this->assertSame('webuser', $this->component->getAuthenticatedUser());

    $viewVars = $this->controller->getViewVars();
    $this->assertSame(['username' => 'webuser'], $viewVars['vv_user'] ?? null);
  }

  /**
   * Test unauthenticated AJAX web requests.
   * Ensures that such requests throw ForbiddenException.
   */
  public function testBeforeFilterWebNoAuthAjaxThrowsForbidden(): void
  {
    $this->component->setConfig('apiUser', false);

    $request = $this->controller->getRequest()->withEnv('HTTP_X_REQUESTED_WITH', 'XMLHttpRequest');
    $this->controller->setRequest($request);

    $event = new Event('Controller.initialize', $this->controller);

    $this->expectException(ForbiddenException::class);
    $this->component->beforeFilter($event);
  }

  /**
   * Test unauthenticated RESTful web requests.
   * Ensures that such requests throw ForbiddenException.
   */
  public function testBeforeFilterWebNoAuthRestfulThrowsForbidden(): void
  {
    $this->component->setConfig('apiUser', false);

    $request = $this->controller->getRequest()->withEnv('HTTP_ACCEPT', 'application/json');
    $this->controller->setRequest($request);

    $event = new Event('Controller.initialize', $this->controller);

    $this->expectException(ForbiddenException::class);
    $this->component->beforeFilter($event);
  }

  /**
   * Test unauthenticated non-AJAX web requests.
   * Ensures that such requests are redirected to a login preparation page and the target is stored.
   */
  public function testBeforeFilterWebNoAuthNonAjaxRedirectsToPrepareLoginAndStoresTarget(): void
  {
    $this->component->setConfig('apiUser', false);

    $request = $this->controller->getRequest()->withRequestTarget('/some/page?x=1');
    $this->controller->setRequest($request);

    $event = new Event('Controller.initialize', $this->controller);
    $this->component->beforeFilter($event);

    $result = $event->getResult();
    $this->assertInstanceOf(Response::class, $result);
    $this->assertSame(302, $result->getStatusCode());
    $this->assertSame('/traffic/prepare-login', $result->getHeaderLine('Location'));

    $target = $this->controller->getRequest()->getSession()->read('Auth.target');
    $this->assertSame('/some/page?x=1', $target);
  }

  /**
   * Test permission calculation with missing action keys.
   * Verifies that an UnauthorizedException is thrown when the action key is missing.
   */
  public function testCalculatePermissionThrowsUnauthorizedOnMissingActionKey(): void
  {
    $this->component->setPermissionsMap([
      'view' => true,
    ]);

    $this->expectException(UnauthorizedException::class);
    $this->component->calculatePermissionPublic('edit', null);
  }

  /**
   * Test menu permissions for different roles.
   * Verifies that the menu permissions are correctly determined based on platform and co-administrator roles.
   */
  #[DataProvider('menuPermissionsProvider')]
  public function testGetMenuPermissionsDifferentRoles(bool $platformAdmin, bool $coAdmin, array $expected): void
  {
    $this->component->rolePlatformAdmin = $platformAdmin;
    $this->component->roleCoAdmin = $coAdmin;

    $actual = $this->component->getMenuPermissions(2);

    $this->assertSame($expected, $actual);
  }

  public static function menuPermissionsProvider(): array
  {
    return [
      'none' => [
        false,
        false,
        [
          'platform' => false,
          'configuration' => false,
          'groups' => false,
          'people' => false,
        ],
      ],
      'coadmin' => [
        false,
        true,
        [
          'platform' => false,
          'configuration' => true,
          'groups' => true,
          'people' => true,
        ],
      ],
      'platform-admin' => [
        true,
        false,
        [
          'platform' => true,
          'configuration' => true,
          'groups' => true,
          'people' => true,
        ],
      ],
      'platform-and-coadmin' => [
        true,
        true,
        [
          'platform' => true,
          'configuration' => true,
          'groups' => true,
          'people' => true,
        ],
      ],
    ];
  }
}

/**
 * Test double that avoids DB/TableRegistry calls by overriding the relevant logic.
 */
final class TestRegistryAuthComponent extends RegistryAuthComponent
{
  public bool $apiAuthWillSucceed = false;
  public ?\Throwable $apiAuthWillThrow = null;

  public bool $permissionForAction = false;

  public bool $rolePlatformAdmin = false;
  public bool $roleCoAdmin = false;

  public bool $throwRecordNotFoundOnPermissionCheck = false;

  /** @var array<string,bool> */
  private array $permissionsMap = [];

  public function setPermissionsMap(array $map): void
  {
    $this->permissionsMap = $map;
  }

  public function calculatePermissionPublic(string $action, ?int $id = null): bool
  {
    return $this->calculatePermission($action, $id);
  }

  protected function authenticateApiUser(): bool
  {
    if (!empty($this->apiAuthWillThrow)) {
      throw $this->apiAuthWillThrow;
    }

    if (empty($_SERVER['PHP_AUTH_USER']) || empty($_SERVER['PHP_AUTH_PW'])) {
      throw new \InvalidArgumentException('auth.api.invalid');
    }

    if ($this->apiAuthWillSucceed) {
      $this->authenticatedUser = (string)$_SERVER['PHP_AUTH_USER'];
      $this->authenticatedApiUser = true;
      $this->cache['api_user']['co_id'] = 1;

      return true;
    }

    throw new \InvalidArgumentException('bad credentials');
  }

  protected function calculatePermission(string $action, ?int $id = null): bool
  {
    if ($this->throwRecordNotFoundOnPermissionCheck) {
      throw new RecordNotFoundException('forced record not found for test');
    }

    return parent::calculatePermission($action, $id);
  }

  protected function calculatePermissions(?int $id = null): array
  {
    // Keep this dead simple: component::calculatePermission() only needs an array keyed by action.
    return $this->permissionsMap ?: [
      'index' => $this->permissionForAction,
      'view' => $this->permissionForAction,
      'edit' => $this->permissionForAction,
      'delete' => $this->permissionForAction,
    ];
  }

  public function isPlatformAdmin(): bool
  {
    return $this->rolePlatformAdmin;
  }

  public function isCoAdmin(?int $coId): bool
  {
    if (!$coId) {
      return false;
    }

    return $this->roleCoAdmin;
  }
}

final class TestController extends Controller
{
  public ?string $willHandleAuthMode = null;
  public bool $controllerPermission = true;

  public function setComponentUnderTest(TestRegistryAuthComponent $component): void
  {
    // no-op
  }

  public function willHandleAuth($event): string
  {
    return $this->willHandleAuthMode ?? 'no';
  }

  public function calculatePermission(): bool
  {
    return $this->controllerPermission;
  }

  public function redirect(string|array|UriInterface $url, int $status = 302): ?Response
  {
    $location = is_string($url) ? $url : Router::url($url);

    return (new Response())
      ->withStatus($status)
      ->withHeader('Location', $location);
  }

  public function getViewVars(): array
  {
    $vars = $this->viewBuilder()->getVars();

    return is_array($vars) ? $vars : [];
  }
}
