<?php

declare(strict_types=1);

namespace App\Controller;

use App\Auth\Authorization;
use App\Http\HttpException;
use App\Model\CommonRoom;
use App\Model\Dormitory;
use App\Model\Reservation;
use App\Repository\DormitoryRepository;
use App\Service\AuthService;
use App\Service\ReservationService;
use App\Service\Translator;
use DateInterval;
use DateTimeImmutable;
use DateTimeZone;

final class ReservationController extends AppController
{
    public function __construct(
        private readonly AuthService $authService,
        private readonly ReservationService $reservationService,
        private readonly DormitoryRepository $dormitoryRepository,
        Translator $translator,
        ?Authorization $authorization = null,
    ) {
        parent::__construct($translator, $authorization);
    }

    public function index(): void
    {
        $caller = $this->authorize(Authorization::ACTION_ROOM_READ);

        $user = $this->authService->currentPrincipal();
        if ($user === null) {
            $this->setNoStoreHeader();
            $this->redirect('/login', 303);
        }

        $sessionUser = $user->toSessionArray();
        $_SESSION['user'] = $sessionUser;

        $dormFilter = $this->queryString('dormitory', null, 50);
        $categoryFilter = $this->queryString('category', null, 40);
        $roomIdFilter = $this->queryInt('room');

        if ($categoryFilter !== null && strtolower($categoryFilter) !== 'all') {
            if (!in_array(strtolower($categoryFilter), CommonRoom::VALID_CATEGORIES, true)) {
                throw HttpException::badRequest(
                    'invalid_parameter',
                    messageKey: 'error.invalid_query_param',
                );
            }
            $categoryFilter = strtolower($categoryFilter);
        }

        $tz = new DateTimeZone(ReservationService::CAMPUS_TIMEZONE);
        $today = (new DateTimeImmutable('now', $tz))->setTime(0, 0, 0);
        $todayStr = $today->format('Y-m-d');

        $days = $this->buildDayTabs($today);
        $dormitories = $this->dormitoryRepository->findAll();
        $dormitoriesPayload = array_map(
            static fn (Dormitory $dormitory): array => $dormitory->toArray(),
            $dormitories,
        );

        $rooms = $this->reservationService->listRooms(date: $todayStr);
        $roomsPayload = array_map(
            static fn (CommonRoom $room): array => $room->toArray(),
            $rooms,
        );

        $userDormCode = strtoupper(trim($user->dormitoryCode()));
        $initialRoomDetails = null;
        $defaultDormCode = $userDormCode;
        $defaultCategory = 'all';

        if ($roomIdFilter !== null) {
            $details = $this->reservationService->getRoomDetails($roomIdFilter, $todayStr, $caller);
            $initialRoomDetails = [
                'room' => $details['room']->toArray(),
                'date' => $details['date'],
                'slots' => $details['slots'],
                'rules' => $details['rules'],
            ];
            $defaultDormCode = strtoupper($details['room']->dormitoryCode());
            $defaultCategory = $details['room']->category();
        } elseif ($dormFilter !== null || $categoryFilter !== null) {
            $defaultDormCode = $this->resolveDormitoryFilterCode($dormFilter, $dormitories);
            $defaultCategory = $categoryFilter !== null ? strtolower($categoryFilter) : 'all';

            $filteredRooms = $this->reservationService->listRooms(
                dormitoryFilter: $defaultDormCode === 'all' ? null : $defaultDormCode,
                category: $defaultCategory === 'all' ? null : $defaultCategory,
                date: $todayStr,
            );
            $pickedRoom = $this->pickDefaultRoom($filteredRooms, $userDormCode);
            if ($pickedRoom !== null) {
                $details = $this->reservationService->getRoomDetails($pickedRoom->id(), $todayStr, $caller);
                $initialRoomDetails = [
                    'room' => $details['room']->toArray(),
                    'date' => $details['date'],
                    'slots' => $details['slots'],
                    'rules' => $details['rules'],
                ];
            }
        } else {
            $defaultRoom = $this->pickDefaultRoom($rooms, $userDormCode);
            if ($defaultRoom !== null) {
                $details = $this->reservationService->getRoomDetails($defaultRoom->id(), $todayStr, $caller);
                $initialRoomDetails = [
                    'room' => $details['room']->toArray(),
                    'date' => $details['date'],
                    'slots' => $details['slots'],
                    'rules' => $details['rules'],
                ];
                $defaultDormCode = strtoupper($defaultRoom->dormitoryCode());
                $defaultCategory = $defaultRoom->category();
            }
        }

        $myReservations = $this->reservationService->listReservations($caller, 'mine');
        $myReservationsPayload = array_map(
            static fn (Reservation $reservation): array => $reservation->toArray(),
            $myReservations,
        );

        $canBook = $this->can(Authorization::ACTION_RESERVATION_CREATE, [
            'dormitoryId' => $caller->dormitoryId,
        ]);
        $canManageDorm = $caller->isStaff();
        $dormReservationsPayload = [];
        if ($canManageDorm) {
            $dormReservations = $this->reservationService->listReservations($caller, 'dorm');
            $dormReservationsPayload = array_map(
                static fn (Reservation $reservation): array => $reservation->toArray(),
                $dormReservations,
            );
        }

        $this->render('reservations', [
            'pageTitle' => $this->trans('reservations.page_title'),
            'metaDescription' => $this->trans('reservations.meta_description'),
            'stylesheets' => ['/css/main.css', '/css/reservations.css'],
            'scripts' => ['/scripts/reservations.js'],
            'currentUser' => $this->normalizeUserViewContext($sessionUser),
            'todayDate' => $todayStr,
            'dayTabs' => $days,
            'dormitories' => $dormitoriesPayload,
            'defaultDormCode' => $defaultDormCode,
            'defaultCategory' => $defaultCategory,
            'canBook' => $canBook,
            'canManageDormReservations' => $canManageDorm,
            'initialRooms' => $roomsPayload,
            'initialRoomDetails' => $initialRoomDetails,
            'initialMyReservations' => $myReservationsPayload,
            'initialDormReservations' => $dormReservationsPayload,
        ]);
    }

    public function showRoom(int $id): void
    {
        $caller = $this->authorize(Authorization::ACTION_ROOM_READ);
        $this->reservationService->getRoomDetails($id, null, $caller);
        $this->redirect('/reservations?room=' . $id, 303);
    }

    /**
     * @param list<Dormitory> $dormitories
     */
    private function resolveDormitoryFilterCode(?string $dormFilter, array $dormitories): string
    {
        if ($dormFilter === null) {
            return 'all';
        }

        $trimmed = trim($dormFilter);
        if ($trimmed === '' || strtolower($trimmed) === 'all') {
            return 'all';
        }

        if (ctype_digit($trimmed)) {
            $id = (int) $trimmed;
            foreach ($dormitories as $dormitory) {
                if ($dormitory->id() === $id) {
                    return strtoupper($dormitory->code());
                }
            }
        }

        $normalized = strtoupper(str_replace('-', '', $trimmed));
        foreach ($dormitories as $dormitory) {
            if (strtoupper(str_replace('-', '', $dormitory->code())) === $normalized) {
                return strtoupper($dormitory->code());
            }
        }

        throw HttpException::badRequest(
            'invalid_parameter',
            messageKey: 'error.invalid_query_param',
        );
    }

    /**
     * @param list<CommonRoom> $rooms
     */
    private function pickDefaultRoom(array $rooms, string $userDormCode): ?CommonRoom
    {
        if ($rooms === []) {
            return null;
        }

        foreach ($rooms as $room) {
            if (
                strtoupper($room->dormitoryCode()) === $userDormCode
                && $room->category() === 'tabletennis'
                && $room->computedAvailability() === CommonRoom::STATUS_AVAILABLE
            ) {
                return $room;
            }
        }

        foreach ($rooms as $room) {
            if (
                strtoupper($room->dormitoryCode()) === $userDormCode
                && $room->computedAvailability() === CommonRoom::STATUS_AVAILABLE
            ) {
                return $room;
            }
        }

        foreach ($rooms as $room) {
            if ($room->computedAvailability() === CommonRoom::STATUS_AVAILABLE) {
                return $room;
            }
        }

        return $rooms[0];
    }

    /**
     * @return list<array{id: string, date: string, label: string}>
     */
    private function buildDayTabs(DateTimeImmutable $today): array
    {
        $isPl = $this->locale() === 'pl';
        $weekdays = $isPl
            ? ['Nd', 'Pn', 'Wt', 'Śr', 'Cz', 'Pt', 'So']
            : ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'];
        $months = $isPl
            ? [1 => 'Sty', 'Lut', 'Mar', 'Kwi', 'Maj', 'Cze', 'Lip', 'Sie', 'Wrz', 'Paź', 'Lis', 'Gru']
            : [1 => 'Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];

        $tabs = [];
        for ($i = 0; $i < 5; $i++) {
            $d = $today->add(new DateInterval('P' . $i . 'D'));
            $dateStr = $d->format('Y-m-d');
            $dayNum = $d->format('j');
            $monthName = $months[(int) $d->format('n')] ?? $d->format('M');
            $weekdayName = $weekdays[(int) $d->format('w')] ?? $d->format('D');

            if ($i === 0) {
                $prefix = $isPl ? 'Dziś' : 'Today';
                $label = sprintf('%s (%s %s)', $prefix, $dayNum, $monthName);
            } else {
                $label = sprintf('%s %s %s', $weekdayName, $dayNum, $monthName);
            }

            $tabs[] = [
                'id' => $dateStr,
                'date' => $dateStr,
                'label' => $label,
            ];
        }

        return $tabs;
    }
}
