<?php

declare(strict_types=1);

namespace App\Controller;

use App\Auth\Authorization;
use App\Model\CommonRoom;
use App\Model\Reservation;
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

        $tz = new DateTimeZone(ReservationService::CAMPUS_TIMEZONE);
        $today = (new DateTimeImmutable('now', $tz))->setTime(0, 0, 0);
        $todayStr = $today->format('Y-m-d');

        $days = $this->buildDayTabs($today);
        $rooms = $this->reservationService->listRooms(date: $todayStr);
        $roomsPayload = array_map(
            static fn (CommonRoom $room): array => $room->toArray(),
            $rooms,
        );

        $userDormCode = strtoupper(trim($user->dormitoryCode()));
        $defaultRoom = $this->pickDefaultRoom($rooms, $userDormCode);
        $initialRoomDetails = null;
        if ($defaultRoom !== null) {
            $details = $this->reservationService->getRoomDetails($defaultRoom->id(), $todayStr, $caller);
            $initialRoomDetails = [
                'room' => $details['room']->toArray(),
                'date' => $details['date'],
                'slots' => $details['slots'],
                'rules' => $details['rules'],
            ];
        }

        $myReservations = $this->reservationService->listReservations($caller, 'mine');
        $myReservationsPayload = array_map(
            static fn (Reservation $reservation): array => $reservation->toArray(),
            $myReservations,
        );

        $this->render('reservations', [
            'pageTitle' => $this->trans('reservations.page_title'),
            'metaDescription' => $this->trans('reservations.meta_description'),
            'stylesheets' => ['/css/main.css', '/css/reservations.css'],
            'scripts' => ['/scripts/reservations.js'],
            'currentUser' => $this->normalizeUserViewContext($sessionUser),
            'todayDate' => $todayStr,
            'dayTabs' => $days,
            'initialRooms' => $roomsPayload,
            'initialRoomDetails' => $initialRoomDetails,
            'initialMyReservations' => $myReservationsPayload,
        ]);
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
