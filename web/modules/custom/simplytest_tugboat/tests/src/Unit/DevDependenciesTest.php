<?php

declare(strict_types=1);

namespace Drupal\Tests\simplytest_tugboat\Unit;

use Drupal\simplytest_ocd\OneClickDemoPluginManager;
use Drupal\simplytest_projects\ProjectTypes;
use Drupal\simplytest_tugboat\PreviewConfigGenerator;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;

/**
 * Runs the command that picks which development dependencies to add.
 */
#[CoversClass(PreviewConfigGenerator::class)]
#[Group('simplytest')]
#[Group('simplytest_tugboat')]
final class DevDependenciesTest extends UnitTestCase {

  private string $directory;

  protected function setUp(): void {
    parent::setUp();
    if ((new ExecutableFinder())->find('jq') === NULL) {
      self::markTestSkipped('The build command needs jq.');
    }
    $this->directory = sys_get_temp_dir() . '/' . uniqid('dev_dependencies_', TRUE);
    mkdir($this->directory . '/stm', recursive: TRUE);
  }

  protected function tearDown(): void {
    if (isset($this->directory)) {
      array_map(unlink(...), glob($this->directory . '/stm/*') ?: []);
      rmdir($this->directory . '/stm');
      rmdir($this->directory);
    }
    parent::tearDown();
  }

  public function testSelectsDrupalProjects(): void {
    $selected = $this->selectDevDependencies([
      'drupal/simple_oauth' => '^5 || ^6',
      'drupal/core_event_dispatcher' => '^4',
      'drupal/core' => '^11',
      'drupal/core-dev' => '^11',
      'drupal/coder' => '^8',
      'drupal/drupal-extension' => '^5',
      'phpstan/phpstan' => '^2',
    ]);

    self::assertSame([
      'drupal/simple_oauth:^5 || ^6',
      'drupal/core_event_dispatcher:^4',
    ], $selected);
  }

  public function testKeepsTheVersionChosenInTheForm(): void {
    $selected = $this->selectDevDependencies(
      ['drupal/simple_oauth' => '^6', 'drupal/tool' => '^1'],
      ['drupal/simple_oauth' => '6.0.0'],
    );

    self::assertSame(['drupal/tool:^1'], $selected);
  }

  public function testProjectWithoutDevDependencies(): void {
    self::assertSame([], $this->selectDevDependencies(NULL));
  }

  /**
   * @param array<string, string>|null $require_dev
   * @param array<string, string> $root_require
   *
   * @return list<string>
   */
  private function selectDevDependencies(?array $require_dev, array $root_require = []): array {
    $package = ['name' => 'drupal/acquia_ai'];
    if ($require_dev !== NULL) {
      $package['require-dev'] = $require_dev;
    }
    // Another package's development dependencies are not the project's.
    $other = ['name' => 'drupal/other', 'require-dev' => ['drupal/unrelated' => '^1']];
    $stm = $this->directory . '/stm';
    file_put_contents("$stm/composer.lock", json_encode(['packages' => [$other, $package]], JSON_THROW_ON_ERROR));
    file_put_contents("$stm/composer.json", json_encode([
      'require' => ['drupal/acquia_ai' => '1.0.x-dev'] + $root_require,
    ], JSON_THROW_ON_ERROR));

    $command = str_replace('/tmp/dev-dependencies.txt', 'selected.txt', $this->selectCommand());
    Process::fromShellCommandline($command, $this->directory)->mustRun();
    return file("$stm/selected.txt", FILE_IGNORE_NEW_LINES) ?: [];
  }

  private function selectCommand(): string {
    $generator = new PreviewConfigGenerator($this->createStub(OneClickDemoPluginManager::class));
    $config = $generator->generate([
      'perform_install' => TRUE,
      'install_profile' => 'standard',
      'drupal_core_version' => '11.4.14',
      'project_type' => ProjectTypes::MODULE,
      'project_version' => '1.0.x-dev',
      'project' => 'acquia_ai',
      'patches' => [],
      'additionals' => [],
      'major_version' => 11,
    ]);
    $commands = array_filter(
      $config['services']['php']['commands']['build'],
      static fn (string $command): bool => str_contains($command, '--slurpfile'),
    );
    self::assertCount(1, $commands);
    return reset($commands);
  }

}
