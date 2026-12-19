<?php

declare(strict_types=1);

namespace App\Controller;

use App\Auth\Authorization;
use App\Http\HttpException;
use App\Model\CommonRoom;
use App\Model\Reservation;
use App\Service\ReservationService;
use App\Service\Translator;

final class ApiReservationController extends AppController
{
    public function __construct(
        private readonly ReservationService $reservationService,
        Translator $translator,
        ?Authorization $authorization = null,
    ) {
        parent::__construct($translator, $authorization);
    }

    public function listRooms(): void
    {
        $this->authorize(Authorization::ACTION_ROOM_READ);

        $dormitory = $this->queryString('dormitory', null, 50);
        $category = $this->queryString('category', null, 40);
        $search = $this->queryString('search', null, 100);
        $date = $this->queryString('date', null, 20);
        $availability = $this->queryString('availability', null, 20);

        if ($category !== null && strtolower($category) !== 'all') {
            if (!in_array(strtolower($category), CommonRoom::VALID_CATEGORIES, true)) {
                throw HttpException::badRequest(
                    'invalid_parameter',
                    messageKey: 'error.invalid_query_param',
                );
            }
        }

        if ($availability !== null && strtolower($availability) !== 'all') {
            $allowedAvailability = [
                CommonRoom::STATUS_AVAILABLE,
                CommonRoom::STATUS_FULL,
                CommonRoom::STATUS_MAINTENANCE,
            ];
            if (!in_array(strtolower($availability), $allowedAvailability, true)) {
                throw HttpException::badRequest(
                    'invalid_parameter',
                    messageKey: 'error.invalid_query_param',
                );
            }
        }

        $rooms = $this->reservationService->listRooms(
            dormitoryFilter: $dormitory,
            category: $category,
            search: $search,
            date: $date,
            availabilityFilter: $availability,
        );

        $this->jsonData(
            array_map(static fn (CommonRoom $room): array => $room->toArray(), $rooms),
            200,
            ['total' => count($rooms)],
        );
    }

    public function showRoom(int $id): void
    {
        $caller = $this->authorize(Authorization::ACTION_ROOM_READ);
        $date = $this->queryString('date', null, 20);

        $details = $this->reservationService->getRoomDetails($id, $date, $caller);

        $this->jsonData([
            'room' => $details['room']->toArray(),
            'date' => $details['date'],
            'slots' => $details['slots'],
            'rules' => $details['rules'],
        ]);
    }

    public function listReservations(): void
    {
        $caller = $this->requireCaller();

        $scope = $this->queryString('scope', 'mine', 20) ?? 'mine';
        $date = $this->queryString('date', null, 20);
        $roomId = $this->queryInt('room_id');
        $status = $this->queryString('status', Reservation::STATUS_CONFIRMED, 20);

        if ($status !== null) {
            $allowedStatuses = [
                Reservation::STATUS_CONFIRMED,
                Reservation::STATUS_CANCELLED,
                Reservation::STATUS_EXPIRED,
                Reservation::STATUS_COMPLETED,
            ];
            if (!in_array(strtolower($status), $allowedStatuses, true)) {
                throw HttpException::badRequest(
                    'invalid_parameter',
                    messageKey: 'error.invalid_query_param',
                );
            }
            $status = strtolower($status);
        }

        $normalizedScope = strtolower(trim($scope));
        if ($normalizedScope === '') {
            $normalizedScope = 'mine';
        }
        if (!in_array($normalizedScope, ['mine', 'dorm'], true)) {
            throw HttpException::badRequest(
                'invalid_parameter',
                messageKey: 'error.invalid_query_param',
            );
        }

        if ($normalizedScope === 'mine') {
            $this->authorize(Authorization::ACTION_RESERVATION_READ, [
                'userId' => $caller->userId,
                'dormitoryId' => $caller->dormitoryId,
            ]);
        } else {
            $this->authorize(Authorization::ACTION_RESERVATION_READ, [
                'dormitoryId' => $caller->dormitoryId,
            ]);
        }

        $reservations = $this->reservationService->listReservations(
            caller: $caller,
            scope: $scope,
            date: $date,
            roomId: $roomId,
            status: $status,
        );

        $this->jsonData(
            array_map(static fn (Reservation $reservation): array => $reservation->toArray(), $reservations),
            200,
            ['total' => count($reservations)],
        );
    }

    public function createReservation(): void
    {
        $caller = $this->requireCaller();
        $this->requireApiCsrf();

        $body = $this->readJsonBody();
        $fields = [];

        $roomIdRaw = $body['room_id'] ?? null;
        $roomId = null;
        if (is_int($roomIdRaw) || (is_string($roomIdRaw) && ctype_digit(trim($roomIdRaw)))) {
            $parsed = filter_var((string) $roomIdRaw, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if ($parsed !== false) {
                $roomId = $parsed;
            }
        }
        if ($roomId === null) {
            $fields['room_id'] = $this->trans('reservations.error_select_room');
        }

        $startsAtRaw = $body['starts_at'] ?? null;
        if (!is_string($startsAtRaw) || trim($startsAtRaw) === '') {
            $fields['starts_at'] = $this->trans('reservations.error_invalid_datetime');
        }

        $endsAtRaw = $body['ends_at'] ?? null;
        if (!is_string($endsAtRaw) || trim($endsAtRaw) === '') {
            $fields['ends_at'] = $this->trans('reservations.error_invalid_datetime');
        }

        $notesRaw = $body['notes'] ?? '';
        if (!is_string($notesRaw)) {
            $fields['notes'] = $this->trans('reservations.error_notes_too_long', ['max' => 500]);
        }

        if ($fields !== []) {
            throw HttpException::unprocessableEntity(
                $fields,
                reset($fields),
                'validation_failed',
            );
        }

        $reservation = $this->reservationService->createReservation(
            caller: $caller,
            roomId: (int) $roomId,
            startsAtInput: (string) $startsAtRaw,
            endsAtInput: (string) $endsAtRaw,
            notes: (string) $notesRaw,
        );

        $this->jsonData(
            $reservation->toArray(),
            201,
            headers: ['Location' => '/api/reservations/' . $reservation->id()],
        );
    }

    public function cancelReservation(int $id): void
    {
        $caller = $this->requireCaller();
        $this->requireApiCsrf();

        $this->reservationService->cancelReservation($caller, $id);
        $this->noContent();
    }
}
