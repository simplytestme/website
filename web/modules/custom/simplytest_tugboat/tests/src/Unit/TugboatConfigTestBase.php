<?php

namespace Drupal\Tests\simplytest_tugboat\Unit;

use Drupal\simplytest_ocd\OneClickDemoPluginManager;
use Drupal\simplytest_tugboat\PreviewConfigGenerator;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Base test class for testing Tugboat configuration generation.
 */
abstract class TugboatConfigTestBase extends UnitTestCase {

  /**
   * The preview config generator.
   *
   * @var \Drupal\simplytest_tugboat\PreviewConfigGenerator
   */
  protected $previewConfigGenerator;

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'simplytest_projects',
    'tugboat',
    'simplytest_tugboat',
  ];

  protected function setUp(): void {
    parent::setUp();
    $this->previewConfigGenerator = new PreviewConfigGenerator(
      $this->createStub(OneClickDemoPluginManager::class)
    );
  }

  /**
   * @param array $parameters
   * @param array $expected_config
   */
  #[DataProvider('configData')]
  public function testConfigData(array $parameters, array $expected_config) {
    $generated_config = $this->previewConfigGenerator->generate($parameters);
    self::assertEquals([
      // Services is the root property, so we do not require test classes to
      // provide it for sample data.
      'services' => $expected_config
    ], $generated_config);
  }

  /**
   * The test data.
   *
   * @return \Generator<array-key, array{array<string, mixed>, array<string, mixed>}>
   */
  abstract public static function configData(): \Generator;

  /**
   * The commands that add a project's development dependencies.
   *
   * @return list<string>
   */
  protected static function devDependencyCommands(string $project): array {
    return [
      str_replace('%s', $project, 'cd stm && jq -r --slurpfile root composer.json \'.packages[] | select(.name == "drupal/%s") | .["require-dev"] // {} | to_entries[] | select((.key | test("^drupal/(?!core$|core-|coder$|drupal-extension$)")) and ($root[0].require[.key] == null)) | "\(.key):\(.value)"\' composer.lock > /tmp/dev-dependencies.txt'),
      'cd stm && xargs -r -d \'\n\' composer require --no-install < /tmp/dev-dependencies.txt || xargs -r -d \'\n\' -n 1 composer require --no-install < /tmp/dev-dependencies.txt || echo "Skipped development dependencies that could not be installed"',
    ];
  }

}
