<?php
/**
 * Core bindings.
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Boot\Providers;

defined( 'ABSPATH' ) || exit;

use Visuaro\ProductDesigner\Admin\Settings\Settings;
use Visuaro\ProductDesigner\Application\Service\AnalyticsService;
use Visuaro\ProductDesigner\Application\Service\AssetService;
use Visuaro\ProductDesigner\Application\Service\DesignService;
use Visuaro\ProductDesigner\Application\Service\PreflightService;
use Visuaro\ProductDesigner\Application\Service\PricingService;
use Visuaro\ProductDesigner\Application\Service\PrintFileService;
use Visuaro\ProductDesigner\Application\Service\ProductConfigService;
use Visuaro\ProductDesigner\Application\Service\TemplateService;
use Visuaro\ProductDesigner\Application\Service\TemplateMediaService;
use Visuaro\ProductDesigner\Boot\Container;
use Visuaro\ProductDesigner\Boot\ServiceProvider;
use Visuaro\ProductDesigner\Database\Migrations\MigrationRunner;
use Visuaro\ProductDesigner\Database\Repositories\AssetRepository;
use Visuaro\ProductDesigner\Database\Repositories\AuditLogRepository;
use Visuaro\ProductDesigner\Database\Repositories\DesignRepository;
use Visuaro\ProductDesigner\Database\Repositories\DesignVersionRepository;
use Visuaro\ProductDesigner\Database\Repositories\EventRepository;
use Visuaro\ProductDesigner\Database\Repositories\FontRepository;
use Visuaro\ProductDesigner\Database\Repositories\JobRepository;
use Visuaro\ProductDesigner\Database\Repositories\OrderDesignRepository;
use Visuaro\ProductDesigner\Database\Repositories\PrintAreaRepository;
use Visuaro\ProductDesigner\Database\Repositories\ProductConfigRepository;
use Visuaro\ProductDesigner\Database\Repositories\TemplateRepository;
use Visuaro\ProductDesigner\Infrastructure\Cache\CacheStore;
use Visuaro\ProductDesigner\Infrastructure\Font\FontManager;
use Visuaro\ProductDesigner\Infrastructure\Image\ImageProcessor;
use Visuaro\ProductDesigner\Infrastructure\Image\MetadataStripper;
use Visuaro\ProductDesigner\Infrastructure\Logger\Logger;
use Visuaro\ProductDesigner\Infrastructure\Storage\SignedUrlGenerator;
use Visuaro\ProductDesigner\Infrastructure\Storage\StorageManager;
use Visuaro\ProductDesigner\Privacy\PrivacyHandlers;
use Visuaro\ProductDesigner\Security\Audit\AuditLogger;
use Visuaro\ProductDesigner\Security\Policy\DesignPolicy;
use Visuaro\ProductDesigner\Security\Policy\GuestIdentity;
use Visuaro\ProductDesigner\Security\Sanitizer\SvgSanitizer;
use Visuaro\ProductDesigner\Security\Sanitizer\ZipInspector;
use Visuaro\ProductDesigner\Security\Token\HmacSigner;
use Visuaro\ProductDesigner\Security\Token\SignedToken;
use Visuaro\ProductDesigner\Security\Validator\DesignDocumentValidator;
use Visuaro\ProductDesigner\Security\Validator\DimensionValidator;
use Visuaro\ProductDesigner\Security\Validator\MagicByteValidator;
use Visuaro\ProductDesigner\Security\Validator\UploadValidator;


/**
 * Binds repositories, infrastructure and application services. Everything is
 * lazy, so a request that never touches the designer builds nothing.
 */
final class CoreServiceProvider extends ServiceProvider {

	public function register(): void {
		$c = $this->container;
		$c->singleton( Settings::class, static fn(): Settings => new Settings() );
		$c->singleton( Logger::class, static fn(): Logger => new Logger() );
		$c->singleton( CacheStore::class, static fn(): CacheStore => new CacheStore() );

		foreach ( array( DesignRepository::class, DesignVersionRepository::class, AssetRepository::class, TemplateRepository::class, PrintAreaRepository::class, ProductConfigRepository::class, OrderDesignRepository::class, JobRepository::class, FontRepository::class, AuditLogRepository::class, EventRepository::class ) as $repository ) {
			$c->singleton( $repository, static fn() => new $repository() );
		}

		$c->singleton( HmacSigner::class, static fn(): HmacSigner => new HmacSigner() );
		$c->singleton( SignedToken::class, static fn( Container $c ): SignedToken => new SignedToken( $c->get( HmacSigner::class ) ) );
		$c->singleton( GuestIdentity::class, static fn( Container $c ): GuestIdentity => new GuestIdentity( $c->get( HmacSigner::class ) ) );
		$c->singleton( DesignPolicy::class, static fn( Container $c ): DesignPolicy => new DesignPolicy( $c->get( GuestIdentity::class ) ) );
		$c->singleton( AuditLogger::class, static fn( Container $c ): AuditLogger => new AuditLogger( $c->get( AuditLogRepository::class ) ) );
		$c->singleton(
			StorageManager::class,
			static function ( Container $c ): StorageManager {
				$settings = $c->get( Settings::class );
				$manager  = new StorageManager( $settings->string( 'storage_driver' ) );
				/**
				 * Fires so add-ons can register more storage drivers (the local
				 * uploads folder is always available).
				 *
				 * @since 1.0.0
				 * @param StorageManager $manager  Manager.
				 * @param Settings       $settings Settings.
				 */
				do_action( 'visuaro/storage/register_drivers', $manager, $settings );
				return $manager;
			}
		);
		$c->singleton( SignedUrlGenerator::class, static fn( Container $c ): SignedUrlGenerator => new SignedUrlGenerator( $c->get( SignedToken::class ), $c->get( StorageManager::class ) ) );
		$c->singleton( ImageProcessor::class, static fn(): ImageProcessor => new ImageProcessor() );
		$c->singleton( MetadataStripper::class, static fn(): MetadataStripper => new MetadataStripper() );
		$c->singleton( SvgSanitizer::class, static fn(): SvgSanitizer => new SvgSanitizer() );
		$c->singleton( ZipInspector::class, static fn(): ZipInspector => new ZipInspector() );
		$c->singleton( MagicByteValidator::class, static fn(): MagicByteValidator => new MagicByteValidator() );
		$c->singleton( DimensionValidator::class, static fn(): DimensionValidator => new DimensionValidator() );
		$c->singleton( UploadValidator::class, static fn( Container $c ): UploadValidator => new UploadValidator( $c->get( MagicByteValidator::class ), $c->get( DimensionValidator::class ), max( 1, $c->get( Settings::class )->int( 'max_upload_mb' ) ) * 1024 * 1024 ) );
		$c->singleton( DesignDocumentValidator::class, static fn(): DesignDocumentValidator => new DesignDocumentValidator() );
		$c->singleton( FontManager::class, static fn( Container $c ): FontManager => new FontManager( $c->get( FontRepository::class ), $c->get( StorageManager::class ), $c->get( SignedUrlGenerator::class ), $c->get( Settings::class ) ) );

		$c->singleton( ProductConfigService::class, static fn( Container $c ): ProductConfigService => new ProductConfigService( $c->get( ProductConfigRepository::class ), $c->get( TemplateRepository::class ), $c->get( PrintAreaRepository::class ), $c->get( StorageManager::class ), $c->get( Settings::class ) ) );
		$c->singleton( PricingService::class, static fn( Container $c ): PricingService => new PricingService( $c->get( Settings::class ), $c->get( ProductConfigService::class ) ) );
		$c->singleton( PreflightService::class, static fn( Container $c ): PreflightService => new PreflightService( $c->get( ProductConfigService::class ), $c->get( AssetRepository::class ) ) );
		$c->singleton( AssetService::class, static fn( Container $c ): AssetService => new AssetService( $c->get( AssetRepository::class ), $c->get( UploadValidator::class ), $c->get( SvgSanitizer::class ), $c->get( MetadataStripper::class ), $c->get( ImageProcessor::class ), $c->get( StorageManager::class ), $c->get( SignedUrlGenerator::class ), $c->get( DesignPolicy::class ), $c->get( Settings::class ) ) );
		$c->singleton( \Visuaro\ProductDesigner\Application\Service\ImageSources::class, static fn( Container $c ): \Visuaro\ProductDesigner\Application\Service\ImageSources => new \Visuaro\ProductDesigner\Application\Service\ImageSources( $c->get( AssetRepository::class ) ) );
		$c->singleton( DesignService::class, static fn( Container $c ): DesignService => new DesignService( $c->get( DesignRepository::class ), $c->get( DesignVersionRepository::class ), $c->get( DesignDocumentValidator::class ), $c->get( DesignPolicy::class ), $c->get( StorageManager::class ), $c->get( AuditLogger::class ), $c->get( Settings::class ), $c->get( \Visuaro\ProductDesigner\Application\Service\ImageSources::class ), $c->get( ProductConfigService::class ) ) );
		$c->singleton( TemplateService::class, static fn( Container $c ): TemplateService => new TemplateService( $c->get( TemplateRepository::class ), $c->get( PrintAreaRepository::class ), $c->get( StorageManager::class ), $c->get( ZipInspector::class ), $c->get( MagicByteValidator::class ), $c->get( SvgSanitizer::class ), $c->get( AuditLogger::class ) ) );
		$c->singleton( TemplateMediaService::class, static fn( Container $c ): TemplateMediaService => new TemplateMediaService( $c->get( TemplateRepository::class ), $c->get( PrintAreaRepository::class ), $c->get( TemplateService::class ), $c->get( StorageManager::class ), $c->get( MagicByteValidator::class ), $c->get( SvgSanitizer::class ), $c->get( AuditLogger::class ) ) );
		$c->singleton( AnalyticsService::class, static fn( Container $c ): AnalyticsService => new AnalyticsService( $c->get( EventRepository::class ), $c->get( DesignRepository::class ), $c->get( OrderDesignRepository::class ), $c->get( Settings::class ) ) );
		$c->singleton( PrivacyHandlers::class, static fn( Container $c ): PrivacyHandlers => new PrivacyHandlers( $c->get( DesignRepository::class ), $c->get( AssetRepository::class ), $c->get( OrderDesignRepository::class ), $c->get( StorageManager::class ) ) );
		$c->singleton( PrintFileService::class, static fn( Container $c ): PrintFileService => new PrintFileService( $c->get( OrderDesignRepository::class ), $c->get( DesignService::class ), $c->get( ProductConfigService::class ), $c->get( AssetRepository::class ), $c->get( \Visuaro\ProductDesigner\Infrastructure\Render\RenderManager::class ), $c->get( StorageManager::class ), $c->get( SignedUrlGenerator::class ), $c->get( Settings::class ), $c->get( \Visuaro\ProductDesigner\Application\Service\StickerLibrary::class ) ) );
		$c->singleton( \Visuaro\ProductDesigner\Application\Service\StickerLibrary::class, static fn( Container $c ) => new \Visuaro\ProductDesigner\Application\Service\StickerLibrary( $c->get( \Visuaro\ProductDesigner\Application\Service\AssetService::class ), $c->get( AssetRepository::class ) ) );
		$c->singleton( \Visuaro\ProductDesigner\Application\Service\ClipartLibrary::class, static fn( Container $c ) => new \Visuaro\ProductDesigner\Application\Service\ClipartLibrary( $c->get( AssetRepository::class ), $c->get( AssetService::class ) ) );
	}

	public function boot(): void {
		// Bundled translations (fallback until a WordPress.org language pack exists, and for Pro).
		add_action( 'init', array( \Visuaro\ProductDesigner\Boot\Translations::class, 'load' ), 1 );
		$c = $this->container;
		add_action(
			'init',
			static function (): void {
				if ( get_option( 'visuaro_flush_rewrite_rules' ) ) {
					delete_option( 'visuaro_flush_rewrite_rules' );
					flush_rewrite_rules( false );
				}
			},
			999
		);
		add_action(
			'init',
			static function () use ( $c ): void {
				if ( ( new MigrationRunner() )->needsMigration() && ( is_admin() || defined( 'WP_CLI' ) ) ) {
					( new MigrationRunner() )->migrate();
				}
				// Switching editions can leave the daily housekeeping unscheduled: put it back.
				if ( ! wp_next_scheduled( 'visuaro/cron/daily' ) ) {
					wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'visuaro/cron/daily' );
				}
				if ( get_option( 'visuaro_version' ) !== VISUARO_VERSION ) {
					\Visuaro\ProductDesigner\Infrastructure\Storage\LocalDriver::ensureDirectories();
					\Visuaro\ProductDesigner\Security\Token\SecretStore::ensureSecret();
					( new \Visuaro\ProductDesigner\Security\Policy\RoleInstaller() )->install( false );
					update_option( 'visuaro_version', VISUARO_VERSION, false );
				}
				$file = isset( $_GET[ SignedUrlGenerator::QUERY_VAR ] ) ? sanitize_text_field( wp_unslash( (string) $_GET[ SignedUrlGenerator::QUERY_VAR ] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				if ( '' !== $file ) {
					$c->get( SignedUrlGenerator::class )->serve( rawurldecode( $file ) );
				}
			},
			5
		);
		add_action(
			'wp_initialize_site',
			static function ( $site ): void {
				\Visuaro\ProductDesigner\Boot\Activator::activateNewSite( (int) $site->blog_id );
			},
			20
		);
		add_action( 'init', static fn() => $c->get( PrivacyHandlers::class )->register(), 20 );
		add_action(
			'visuaro/cron/daily',
			static function () use ( $c ): void {
				$c->get( \Visuaro\ProductDesigner\Infrastructure\Queue\Queue::class )->push( \Visuaro\ProductDesigner\Infrastructure\Queue\Jobs\PurgeAbandonedDesignsJob::TYPE, array() );
			}
		);
	}
}
