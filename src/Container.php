<?php

declare(strict_types=1);

namespace App;

use App\Auth\Authorization;
use App\Controller\AdminController;
use App\Controller\AdminRoomController;
use App\Controller\ApiAdminController;
use App\Controller\ApiReservationController;
use App\Controller\DashboardController;
use App\Controller\DefaultController;
use App\Controller\LocaleController;
use App\Controller\ProfileController;
use App\Controller\ReservationController;
use App\Controller\SecurityController;
use App\Database\MigrationRunner;
use App\Http\ErrorHandler;
use App\Repository\AuditLogRepository;
use App\Repository\CommonRoomRepository;
use App\Repository\DormitoryRepository;
use App\Repository\ReservationRepository;
use App\Repository\UserRepository;
use App\Service\AdminUserService;
use App\Service\AuthService;
use App\Service\CronJobRunner;
use App\Service\MailService;
use App\Service\ProfileService;
use App\Service\RateLimiter;
use App\Service\ReservationCronService;
use App\Service\ReservationService;
use App\Service\RoomRuleService;
use App\Service\Translator;
use App\Service\UploadService;
use App\Support\CampusClock;
use Closure;
use PDO;
use RuntimeException;

final class Container
{
    /** @var array<string, Closure(self): object> */
    private array $factories = [];

    /** @var array<string, object> */
    private array $instances = [];

    /** @var array<string, true> */
    private array $resolving = [];

    /**
     * Build the application Composition Root with shared per-request services.
     */
    public static function createDefault(): self
    {
        $container = new self();

        $container->singleton(PDO::class, static fn (): PDO => Database::createConnection());

        $container->singleton(
            MigrationRunner::class,
            static fn (self $c): MigrationRunner => new MigrationRunner(
                $c->get(PDO::class),
                dirname(__DIR__) . '/database/migrations',
                dirname(__DIR__) . '/database/seed.sql',
            ),
        );

        $container->singleton(
            DormitoryRepository::class,
            static fn (self $c): DormitoryRepository => new DormitoryRepository($c->get(PDO::class)),
        );
        $container->singleton(
            UserRepository::class,
            static fn (self $c): UserRepository => new UserRepository($c->get(PDO::class)),
        );
        $container->singleton(
            CommonRoomRepository::class,
            static fn (self $c): CommonRoomRepository => new CommonRoomRepository($c->get(PDO::class)),
        );
        $container->singleton(
            ReservationRepository::class,
            static fn (self $c): ReservationRepository => new ReservationRepository($c->get(PDO::class)),
        );
        $container->singleton(
            AuditLogRepository::class,
            static fn (self $c): AuditLogRepository => new AuditLogRepository($c->get(PDO::class)),
        );

        $container->singleton(
            RateLimiter::class,
            static fn (self $c): RateLimiter => new RateLimiter(
                $c->get(AuditLogRepository::class),
                $c->get(CampusClock::class),
            ),
        );

        $container->singleton(
            AuthService::class,
            static fn (self $c): AuthService => new AuthService(
                $c->get(UserRepository::class),
                $c->get(DormitoryRepository::class),
                $c->get(MailService::class),
                $c->get(Translator::class),
                $c->get(AuditLogRepository::class),
                $c->get(RateLimiter::class),
                $c->get(CampusClock::class),
            ),
        );

        $container->singleton(
            ProfileService::class,
            static fn (self $c): ProfileService => new ProfileService(
                $c->get(PDO::class),
                $c->get(UserRepository::class),
                $c->get(AuthService::class),
                $c->get(Authorization::class),
                $c->get(MailService::class),
                $c->get(Translator::class),
                $c->get(AuditLogRepository::class),
                $c->get(CampusClock::class),
                $c->get(RateLimiter::class),
            ),
        );

        $container->singleton(
            Authorization::class,
            static fn (): Authorization => new Authorization(),
        );

        $container->singleton(
            Translator::class,
            static fn (): Translator => new Translator(dirname(__DIR__) . '/lang'),
        );

        $container->singleton(
            UploadService::class,
            static fn (self $c): UploadService => new UploadService(
                dirname(__DIR__) . '/public/uploads',
                $c->get(Translator::class),
            ),
        );

        $container->singleton(
            MailService::class,
            static fn (): MailService => MailService::fromEnv(),
        );

        $container->singleton(
            CampusClock::class,
            static fn (): CampusClock => new CampusClock(),
        );

        $container->singleton(
            CronJobRunner::class,
            static fn (self $c): CronJobRunner => new CronJobRunner($c->get(PDO::class)),
        );

        $container->singleton(
            ReservationCronService::class,
            static fn (self $c): ReservationCronService => new ReservationCronService(
                $c->get(PDO::class),
                $c->get(MailService::class),
                $c->get(Translator::class),
                $c->get(CronJobRunner::class),
                $c->get(CampusClock::class),
            ),
        );

        $container->singleton(
            ReservationService::class,
            static fn (self $c): ReservationService => new ReservationService(
                $c->get(PDO::class),
                $c->get(CommonRoomRepository::class),
                $c->get(ReservationRepository::class),
                $c->get(Authorization::class),
                $c->get(Translator::class),
                $c->get(CampusClock::class),
            ),
        );

        $container->singleton(
            AdminUserService::class,
            static fn (self $c): AdminUserService => new AdminUserService(
                $c->get(PDO::class),
                $c->get(UserRepository::class),
                $c->get(DormitoryRepository::class),
                $c->get(Authorization::class),
                $c->get(Translator::class),
                $c->get(AuditLogRepository::class),
            ),
        );

        $container->singleton(
            RoomRuleService::class,
            static fn (self $c): RoomRuleService => new RoomRuleService(
                $c->get(PDO::class),
                $c->get(CommonRoomRepository::class),
                $c->get(DormitoryRepository::class),
                $c->get(ReservationRepository::class),
                $c->get(Authorization::class),
                $c->get(Translator::class),
                $c->get(UploadService::class),
                $c->get(CampusClock::class),
                $c->get(MailService::class),
            ),
        );

        $container->singleton(
            AdminController::class,
            static fn (self $c): AdminController => new AdminController(
                $c->get(AuthService::class),
                $c->get(AdminUserService::class),
                $c->get(Translator::class),
                $c->get(Authorization::class),
            ),
        );
        $container->singleton(
            AdminRoomController::class,
            static fn (self $c): AdminRoomController => new AdminRoomController(
                $c->get(AuthService::class),
                $c->get(RoomRuleService::class),
                $c->get(Translator::class),
                $c->get(Authorization::class),
            ),
        );
        $container->singleton(
            ApiAdminController::class,
            static fn (self $c): ApiAdminController => new ApiAdminController(
                $c->get(AdminUserService::class),
                $c->get(Translator::class),
                $c->get(Authorization::class),
            ),
        );

        $container->singleton(
            DashboardController::class,
            static fn (self $c): DashboardController => new DashboardController(
                $c->get(AuthService::class),
                $c->get(Translator::class),
                $c->get(Authorization::class),
            ),
        );
        $container->singleton(
            ProfileController::class,
            static fn (self $c): ProfileController => new ProfileController(
                $c->get(AuthService::class),
                $c->get(ProfileService::class),
                $c->get(Translator::class),
                $c->get(Authorization::class),
            ),
        );
        $container->singleton(
            ReservationController::class,
            static fn (self $c): ReservationController => new ReservationController(
                $c->get(AuthService::class),
                $c->get(ReservationService::class),
                $c->get(DormitoryRepository::class),
                $c->get(Translator::class),
                $c->get(Authorization::class),
                $c->get(CampusClock::class),
            ),
        );
        $container->singleton(
            ApiReservationController::class,
            static fn (self $c): ApiReservationController => new ApiReservationController(
                $c->get(ReservationService::class),
                $c->get(Translator::class),
                $c->get(Authorization::class),
            ),
        );
        $container->singleton(
            DefaultController::class,
            static fn (self $c): DefaultController => new DefaultController(
                $c->get(Translator::class),
                $c->get(Authorization::class),
            ),
        );
        $container->singleton(
            LocaleController::class,
            static fn (self $c): LocaleController => new LocaleController(
                $c->get(Translator::class),
                $c->get(Authorization::class),
            ),
        );
        $container->singleton(
            SecurityController::class,
            static fn (self $c): SecurityController => new SecurityController(
                $c->get(DormitoryRepository::class),
                $c->get(AuthService::class),
                $c->get(Translator::class),
                $c->get(Authorization::class),
            ),
        );

        $container->singleton(
            ErrorHandler::class,
            static fn (self $c): ErrorHandler => new ErrorHandler(
                $c->get(DefaultController::class),
                $c->get(Translator::class),
            ),
        );

        return $container;
    }

    /**
     * Register a lazy shared factory resolved at most once per container instance.
     *
     * @param Closure(self): object $factory
     */
    public function singleton(string $id, Closure $factory): void
    {
        $this->factories[$id] = $factory;
        unset($this->instances[$id]);
    }

    /**
     * Register a pre-built shared instance (useful for tests and overrides).
     */
    public function instance(string $id, object $service): void
    {
        $this->instances[$id] = $service;
        unset($this->factories[$id]);
    }

    public function has(string $id): bool
    {
        return isset($this->instances[$id]) || isset($this->factories[$id]);
    }

    /**
     * Resolve a registered service by identifier or class name.
     *
     * @template T of object
     * @param class-string<T>|string $id
     * @return T|object
     */
    public function get(string $id): object
    {
        if (isset($this->instances[$id])) {
            return $this->instances[$id];
        }

        if (!isset($this->factories[$id])) {
            throw new RuntimeException('Service not registered in container: ' . $id);
        }

        if (isset($this->resolving[$id])) {
            throw new RuntimeException('Circular dependency detected while resolving: ' . $id);
        }

        $this->resolving[$id] = true;
        try {
            $service = ($this->factories[$id])($this);
        } finally {
            unset($this->resolving[$id]);
        }

        $this->instances[$id] = $service;

        return $service;
    }
}
