<?php

namespace Drupal\simplytest_launch\Controller;

use Drupal\Component\Serialization\Json;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Database\Connection;
use Drupal\Core\DependencyInjection\ContainerInjectionInterface;
use Drupal\Core\Render\Markup;
use Drupal\Core\Routing\LocalRedirectResponse;
use Drupal\Core\TypedData\TypedDataManagerInterface;
use Drupal\Core\Url;
use Drupal\simplytest_launch\Exception\UnprocessableHttpEntityException;
use Drupal\simplytest_launch\TypedData\InstanceLaunchDefinition;
use Drupal\simplytest_projects\ProjectFetcher;
use Drupal\simplytest_projects\ProjectVersionManager;
use Drupal\simplytest_tugboat\Exception\LaunchLimitExceededException;
use Drupal\simplytest_tugboat\InstanceManagerInterface;
use Drupal\simplytest_tugboat\LaunchResponse;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\ServiceUnavailableHttpException;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;

/**
 * Returns responses for config module routes.
 */
class SimplyTestLaunch implements ContainerInjectionInterface {

  private const string NOT_A_SUBMISSION = 'The request body must be a JSON object describing the launch.';

  public function __construct(
    private readonly ProjectFetcher $projectFetcher,
    private readonly InstanceManagerInterface $instanceManager,
    private readonly TypedDataManagerInterface $typedDataManager,
    private readonly Connection $database,
    private readonly ProjectVersionManager $projectVersionManager
  ) {
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  public static function create(ContainerInterface $container) {
    return new static(
      $container->get('simplytest_projects.fetcher'),
      $container->get('simplytest_tugboat.instance_manager'),
      $container->get('typed_data_manager'),
      $container->get('database'),
      $container->get('simplytest_projects.project_version_manager')
    );
  }

  /**
   * The home page, which forwards launch links to the launch form.
   *
   * The progress page used to hand out launch links to the home page.
   *
   * @return array<string, mixed>|\Drupal\Core\Routing\LocalRedirectResponse
   */
  public function home(Request $request): array|LocalRedirectResponse {
    if ($request->query->has('project')) {
      // The page and this redirect share a route but vary by unrelated
      // contexts, which Dynamic Page Cache cannot store side by side.
      $response = $this->redirectToConfigure($request->query->all());
      $response->getCacheableMetadata()->setCacheMaxAge(0);
      return $response;
    }
    return [
      '#markup' => Markup::create('<div class="simplytest-react-component" id="home_mount"></div>'),
      '#attached' => [
        'library' => [
          'simplytest_theme/launcher',
        ],
      ],
      '#cache' => [
        'contexts' => ['url.query_args:project'],
      ],
    ];
  }

  public function configure(Request $request): array {
    return [
      'mount' => [
        '#markup' => Markup::create('<div class="simplytest-react-component" id="launcher_mount"></div>'),
        '#attached' => [
          'library' => [
            'simplytest_theme/launcher',
          ],
          'drupalSettings' => [
            // Pass custom launcher values to drupalSettings.
            'launcher' => $request->query->get('launcher'),
          ],
        ],
      ],
    ];
  }

  /**
   * Return response for the controller.
   */
  public function projectSelector(string $project, string $version, Request $request): LocalRedirectResponse {
    if (str_ends_with($version, 'x')) {
      $version .= '-dev';
    }
    $query = [
        'project' => $project,
        'version' => $version
    ] + $request->query->all();

    $count = (int) $this->database->select('simplytest_project', 'p')
      ->condition('shortname', $project)
      ->countQuery()
      ->execute()
      ->fetchField();
    if ($count === 0) {
      // @note on project insert, the release history is automatically fetched.
      // @see simplytest_projects_simplytest_project_insert
      $this->projectFetcher->fetchProject($project);
    }
    else if ($version !== '') {
      $release = $this->projectVersionManager->getRelease($project, $version);
      if ($release === NULL) {
        $this->projectVersionManager->updateData($project);
      }
    }

    $response = $this->redirectToConfigure($query);
    $response->addCacheableDependency(
      (new CacheableMetadata())->addCacheTags(["project_versions:$project"])
    );
    return $response;
  }

  /**
   * @param array<string, mixed> $query
   */
  private function redirectToConfigure(array $query): LocalRedirectResponse {
    $configure_url = Url::fromRoute('simplytest_launch.configure', [], [
      'query' => $query,
    ])->toString(TRUE);

    $response = new LocalRedirectResponse($configure_url->getGeneratedUrl());
    $response->addCacheableDependency($configure_url);
    $response->addCacheableDependency(
      (new CacheableMetadata())->addCacheContexts(['url.query_args'])
    );
    return $response;
  }

  /**
   * Project launcher service for react.
   */
  public function launchProject(Request $request): JsonResponse {
    $content = $request->getContent();
    $submission = Json::decode($content);
    $this->validateSubmission($submission);

    try {
       $instance = $this->instanceManager->launchInstance($submission);
    }
    catch (LaunchLimitExceededException $e) {
      throw new TooManyRequestsHttpException($e->retryAfter, $e->getMessage(), $e);
    }
    catch (\Throwable $e) {
      throw new ServiceUnavailableHttpException(null, $e->getMessage(), $e);
    }
    return LaunchResponse::fromInstance($instance);
  }

  /**
   * Rejects a submission that does not describe a launch we can build.
   *
   * @throws \Symfony\Component\HttpKernel\Exception\BadRequestHttpException
   *   When the body is not a JSON object.
   * @throws \Drupal\simplytest_launch\Exception\UnprocessableHttpEntityException
   *   When the submission breaks a constraint, listing every violation.
   */
  private function validateSubmission(mixed $data): void {
    if (!is_array($data)) {
      throw new BadRequestHttpException(self::NOT_A_SUBMISSION);
    }
    // Typed data builds nested properties as validation reaches them, so a
    // property of the wrong shape throws from either call.
    try {
      $constraints = $this->typedDataManager
        ->create(InstanceLaunchDefinition::create(), $data)
        ->validate();
    }
    catch (\InvalidArgumentException) {
      throw new BadRequestHttpException(self::NOT_A_SUBMISSION);
    }
    if ($constraints->count() > 0) {
      $exception = new UnprocessableHttpEntityException();
      $exception->setViolations($constraints);
      throw $exception;
    }
  }

}
