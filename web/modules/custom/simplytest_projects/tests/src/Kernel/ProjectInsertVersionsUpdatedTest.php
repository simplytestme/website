<?php declare(strict_types=1);

namespace Drupal\Tests\simplytest_projects\Kernel;

use Drupal\Core\Database\Database;
use Drupal\KernelTests\KernelTestBase;
use Drupal\simplytest_projects\CoreVersionManager;
use Drupal\simplytest_projects\Entity\SimplytestProject;
use Drupal\simplytest_projects\ProjectTypes;
use Drupal\simplytest_projects\ProjectVersionManager;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

#[Group('simplytest')]
#[Group('simplytest_projects')]
#[RunTestsInSeparateProcesses]
final class ProjectInsertVersionsUpdatedTest extends KernelTestBase {

  protected static $modules = [
    'simplytest_projects',
    'simplytest_projects_test',
  ];

  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('simplytest_project');
    $this->installSchema('simplytest_projects', CoreVersionManager::TABLE_NAME);
    $this->installSchema('simplytest_projects', ProjectVersionManager::TABLE_NAME);
  }

  public function testVersionsExistAfterInsert() {
    $project = SimplytestProject::create([
      'title' => 'Pathauto',
      'shortname' => 'pathauto',
      'sandbox' => "0",
      'type' => ProjectTypes::MODULE,
      'creator' => 'Dave Reid',
    ]);
    $project->save();

    $project_version_manager = $this->container->get('simplytest_projects.project_version_manager');
    $releases = $project_version_manager->getAllReleases($project->getShortname());
    $this->assertNotEmpty($releases);
  }

  /**
   * A release another request stored first does not fail the import.
   *
   * The form asks for an unknown project's versions while it imports the
   * project, so both requests store the same releases. The import runs in a
   * transaction, and on MySQL that cannot see rows committed after it started.
   *
   * @see https://git.drupalcode.org/project/simplytest/-/work_items/3621814
   */
  public function testInsertWhenAnotherRequestStoredARelease(): void {
    $database = $this->container->get('database');
    if ($database->driver() !== 'mysql') {
      self::markTestSkipped('The race depends on MySQL transaction isolation.');
    }
    Database::addConnectionInfo('other_request', 'default', Database::getConnectionInfo()['default']);
    $other_request = Database::getConnection('default', 'other_request');
    $project_version_manager = $this->container->get('simplytest_projects.project_version_manager');

    $transaction = $database->startTransaction();
    // The first read fixes what the transaction can see.
    self::assertSame([], $project_version_manager->getAllReleases('pathauto'));
    $other_request->insert(ProjectVersionManager::TABLE_NAME)
      ->fields([
        'short_name' => 'pathauto',
        'version' => '8.x-1.8',
        'tag' => 'stale',
        'date' => 0,
        'status' => 0,
        'core_compatibility' => '',
      ])
      ->execute();
    SimplytestProject::create([
      'title' => 'Pathauto',
      'shortname' => 'pathauto',
      'sandbox' => '0',
      'type' => ProjectTypes::MODULE,
      'creator' => 'Dave Reid',
    ])->save();
    $transaction->commitOrRelease();
    Database::removeConnection('other_request');

    $projects = $this->container->get('entity_type.manager')
      ->getStorage('simplytest_project')
      ->loadByProperties(['shortname' => 'pathauto']);
    self::assertCount(1, $projects);
    self::assertSame('8.x-1.8', $project_version_manager->getRelease('pathauto', '8.x-1.8')['tag'] ?? NULL);
  }

}
