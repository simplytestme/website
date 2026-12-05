<?php

namespace Drupal\Tests\simplytest_ocd\Unit;

use Drupal\simplytest_ocd\Plugin\OneClickDemo\Commerce;

/**
 *
 */
final class CommerceConfigTest extends OneClickDemoConfigTestBase {

  protected static string $pluginId = 'oneclickdemo_commerce';
  protected static string $pluginClass = Commerce::class;

  /**
   *
   */
  #[\Override]
  protected function getExpectedConfig(): array {
    return [
      'php' => [
        'image' => 'tugboatqa/php:8.3-apache',
        'default' => TRUE,
        'depends' => 'mysql',
        'commands' => [
          'build' => [
            'php -m | grep -qi bcmath || docker-php-ext-install bcmath',
            'php -m | grep -qi mysqli || docker-php-ext-install mysqli',
            'a2enmod headers rewrite',
            'command -v yq > /dev/null || (wget -q https://github.com/mikefarah/yq/releases/latest/download/yq_linux_amd64 -O /usr/local/bin/yq && chmod +x /usr/local/bin/yq)',
            'composer config --global policy.advisories.block false',
            'echo "memory_limit = 512M" >> /usr/local/etc/php/conf.d/my-php.ini',
            'rm -rf "${DOCROOT}"',
            'echo "SIMPLYEST_STAGE_DOWNLOAD"',
            'cd "${TUGBOAT_ROOT}" && composer create-project centarro/commerce-kickstart-project stm --no-install --stability dev --no-interaction',
            'cd "${TUGBOAT_ROOT}/stm" && composer config bin-dir --unset',
            'cd "${TUGBOAT_ROOT}/stm" && composer require "drupal/commerce:>=3.3.14 <3.4" --no-update',
            'cd "${TUGBOAT_ROOT}/stm" && composer install',
            'ln -snf "${TUGBOAT_ROOT}/stm/web" "${DOCROOT}"',
            'echo "SIMPLYEST_STAGE_PATCHING"',
            'cd stm && composer update --no-ansi',
            'echo "SIMPLYEST_STAGE_INSTALLING"',
            'cd "${DOCROOT}" && chmod -R 777 sites/default',
            'cd "${DOCROOT}" && mkdir -p sites/default/files/private',
            'echo \'$settings["file_private_path"] = "sites/default/files/private";\' >> ${DOCROOT}/sites/default/settings.php',
            'cd "${DOCROOT}" && ../vendor/bin/drush si ../recipes/commerce_kickstart_demo --db-url=mysql://tugboat:tugboat@mysql:3306/tugboat --account-name=admin --account-pass=admin -y',
            'cd "${DOCROOT}" && ../vendor/bin/drush config-set system.logging error_level verbose -y',
            'chown -R www-data:www-data "${DOCROOT}"/sites/default/files',
            'echo "SIMPLYEST_STAGE_FINALIZE"',
            'cd "${DOCROOT}" && echo "SIMPLYTEST_LOGIN_URL $(../vendor/bin/drush uli --uri="${TUGBOAT_DEFAULT_SERVICE_URL}" /)"',
          ],
        ],
      ],
      'mysql' => [
        'image' => 'tugboatqa/mysql:8',
      ],
    ];
  }

}
