<?php

use Glpi\Api\APIRest;

use function Safe\preg_match;

/**
 * REST API of the plugin, see apirest.md
 *
 * Sessions, tokens, parameters and responses are handled by the GLPI REST API (v1).
 *
 * @phpstan-import-type ReservationRow from PluginReservationReservation
 */
class PluginReservationApi extends APIRest
{
    public static function getTypeName($nb = 0)
    {
        return __('Reservation Plugin Rest API');
    }

    public function call()
    {
        $this->request_uri = PluginReservationValue::toString($_SERVER['REQUEST_URI'] ?? '');
        $this->verb = PluginReservationValue::toString($_SERVER['REQUEST_METHOD'] ?? '');

        // GLPI serves this script through its own index.php, so PATH_INFO can't be used
        $path = explode('?', $this->request_uri, 2)[0];
        if (preg_match('#^.*?/apirest\.php(?:/api(?=/))?(.*)$#', $path, $matches)) {
            $path = PluginReservationValue::toString($matches[1]);
        }
        $url_elements = explode('/', trim($path, '/'));
        $this->url_elements = $url_elements;
        $resource = $url_elements[0];
        $is_inline_doc = $resource === '' || $resource === 'api';

        $this->cors();
        $this->parseIncomingParams($is_inline_doc);
        $this->debug = isset($this->parameters['debug']);

        $this->retrieveSession();
        $this->initApi();

        if (isset($this->parameters['session_write'])) {
            $this->session_write = (bool) $this->parameters['session_write'];
        }

        if ($is_inline_doc) {
            $this->inlineDocumentation(Plugin::getPhpDir('reservation', false) . '/apirest.md');
            return;
        }

        switch ($resource) {
            case 'initSession':
                $this->session_write = true;
                $this->returnResponse($this->initSession($this->parameters));
                return;
            case 'killSession':
                $this->session_write = true;
                $this->initEndpoint(true, $resource);
                $this->returnResponse($this->killSession());
                return;
            case 'reservationItem':
                // Requires a valid session
                $this->initEndpoint(true, $resource);
                $this->reservationItemRoutes();
                return;
            default:
                $this->resourceNotFoundError();
        }
    }

    private function reservationItemRoutes(): void
    {
        switch ($this->url_elements[1] ?? '') {
            case 'checkin':
                $this->checkinReservation();
                break;
            case 'checkout':
                $this->checkoutReservation();
                break;
            case 'nextReservation':
                $this->nextReservation();
                break;
            case 'currentReservation':
                $this->currentReservation();
                break;
            case 'currentOrNextReservation':
                $this->currentOrNextReservation();
                break;
            case 'todayReservationOfUserId':
                $this->todayReservationOfUserId();
                break;
            case 'searchReservations':
                $this->searchReservations();
                break;
            case 'searchReservationItems':
                $this->searchReservationItems();
                break;
            case 'category':
                $this->getCategory();
                break;
            default:
                $this->resourceNotFoundError();
        }
    }

    /**
     * Items reserved by a user on a period
     */
    private function searchReservations(): void
    {
        $this->checkReadRequest();
        [$begin, $end] = $this->getPeriod();
        $user = filter_var($this->parameters['user'] ?? null, FILTER_VALIDATE_INT);
        if ($user === false) {
            $this->missingParameterError('user');
        }

        $reservations = $this->findReservations([
            ['begin' => ['>=', $begin]],
            ['end' => ['<=', $end]],
            ['users_id' => $user],
        ]);
        if ($reservations === []) {
            $this->messageNotfoundError();
        }

        $response = [];
        foreach ($reservations as $reservation) {
            $response[] = $this->getReservationItemData($reservation['reservationitems_id']);
        }
        $this->returnResponse($response);
    }

    /**
     * Items available on a period, with their custom category
     */
    private function searchReservationItems(): void
    {
        $this->checkReadRequest();
        $this->checkCustomCategories();
        [$begin, $end] = $this->getPeriod();

        $items = PluginReservationCategory::getReservationItems($begin, $end, true);
        if ($items === []) {
            $this->messageNotfoundError();
        }

        $response = [];
        foreach ($items as $item) {
            $response[] = $this->getReservationItemData($item['id'], [
                'category' => [
                    'id' => $item['category_id'],
                    'name' => $item['category_name'],
                    'priority' => $item['items_priority'],
                ],
            ]);
        }
        $this->returnResponse($response);
    }

    /**
     * Custom category of an item
     */
    private function getCategory(): void
    {
        $this->checkReadRequest();
        $this->checkCustomCategories();
        $id = $this->getAccessibleItemId();

        $category_id = PluginReservationCategory_Item::getCategoryId($id);
        if ($category_id === null) {
            $this->messageNotfoundError();
        }
        $this->returnResponse([$category_id]);
    }

    private function currentReservation(): void
    {
        $this->checkReadRequest();
        $now = date('Y-m-d H:i:s');
        $this->returnFirstReservation([
            ['reservationitems_id' => $this->getAccessibleItemId()],
            ['begin' => ['<=', $now]],
            ['end' => ['>=', $now]],
        ]);
    }

    private function nextReservation(): void
    {
        $this->checkReadRequest();
        $this->returnFirstReservation([
            ['reservationitems_id' => $this->getAccessibleItemId()],
            ['begin' => ['>=', date('Y-m-d H:i:s')]],
        ]);
    }

    private function currentOrNextReservation(): void
    {
        $this->checkReadRequest();
        $this->returnFirstReservation([
            ['reservationitems_id' => $this->getAccessibleItemId()],
            ['end' => ['>=', date('Y-m-d H:i:s')]],
        ]);
    }

    /**
     * First reservation of the day that a user has not checked in yet
     */
    private function todayReservationOfUserId(): void
    {
        $this->checkReadRequest();
        $this->returnFirstReservation([
            ['users_id' => $this->getId()],
            ['end' => ['>=', date('Y-m-d H:i:s')]],
            ['begin' => ['<=', date('Y-m-d 23:59:59')]],
            ['checkindate' => null],
        ]);
    }

    private function checkinReservation(): void
    {
        $this->checkWriteRequest();
        if (!PluginReservationConfig::getConfigurationValue('checkin', 0)) {
            $this->returnError(__('check in function is not enabled'), 400, 'ERROR_METHOD_NOT_ALLOWED');
        }

        $reservations = $this->findReservations([
            ['reservationitems_id' => $this->getAccessibleItemId()],
            ['end' => ['>=', date('Y-m-d H:i:s')]],
            ['checkindate' => null],
        ]);
        if ($reservations === []) {
            $this->messageNotfoundError();
        }

        $id = $reservations[0]['reservations_id'];
        if (!PluginReservationReservation::canManageReservationsOf($reservations[0]['users_id'])) {
            $this->messageRightError();
        }
        try {
            $success = PluginReservationReservation::checkinReservation($id);
            $message = $success ? '' : 'error in glpi !';
        } catch (Exception $e) {
            $success = false;
            $message = $e->getMessage();
        }
        $this->returnResponse([$id => (bool) $success, 'message' => $message], $success ? 200 : 404);
    }

    private function checkoutReservation(): void
    {
        $this->checkWriteRequest();

        $now = date('Y-m-d H:i:s');
        $reservations = $this->findReservations([
            ['reservationitems_id' => $this->getAccessibleItemId()],
            ['begin' => ['<=', $now]],
            ['end' => ['>=', $now]],
            ['effectivedate' => null],
        ]);
        if ($reservations === []) {
            $this->messageNotfoundError();
        }
        // a reservation can end at the very moment when the next one begins
        if (count($reservations) > 1) {
            $this->returnError(__('several reservations match, nothing has been changed', 'reservation'), 409, 'ERROR_MULTIPLE_RESERVATIONS');
        }

        $id = $reservations[0]['reservations_id'];
        if (!PluginReservationReservation::canManageReservationsOf($reservations[0]['users_id'])) {
            $this->messageRightError();
        }
        try {
            PluginReservationReservation::checkoutReservation($id);
        } catch (Exception $e) {
            $this->returnResponse([$id => false, 'message' => $e->getMessage()]);
        }
        $this->returnResponse([$id => true, 'message' => '']);
    }

    /**
     * Check the HTTP method and the rights needed to read reservations
     */
    private function checkReadRequest(): void
    {
        if ($this->verb !== 'GET') {
            $this->returnResponse('Use GET request !', 400);
        }
        if (!Session::haveRightsOr(Reservation::$rightname, [READ, ReservationItem::RESERVEANITEM, CREATE, UPDATE, DELETE])) {
            $this->messageRightError();
        }
    }

    /**
     * Check the HTTP method and the rights needed to update reservations, which are the same as in front/query.php
     */
    private function checkWriteRequest(): void
    {
        if ($this->verb !== 'PUT') {
            $this->returnResponse('Use PUT request !', 400);
        }
        $rights = [CREATE, UPDATE, DELETE];
        if (PluginReservationConfig::getConfigurationValue('read_make_access')) {
            $rights = [READ, ReservationItem::RESERVEANITEM, CREATE, UPDATE, DELETE, PURGE];
        }
        if (!Session::haveRightsOr(Reservation::$rightname, $rights)) {
            $this->messageRightError();
        }
    }

    private function checkCustomCategories(): void
    {
        if (!PluginReservationConfig::getConfigurationValue('custom_categories', 0)) {
            $this->returnError(__('custom categories is not enabled'), 400, 'ERROR_METHOD_NOT_ALLOWED');
        }
    }

    /**
     * Get the reservations matching some criteria on items that the user can access, the oldest first
     *
     * @param array<mixed> $filters
     *
     * @return list<ReservationRow>
     */
    private function findReservations(array $filters): array
    {
        $reservations = PluginReservationReservation::getAllReservations($filters);
        usort($reservations, static fn(array $a, array $b): int => strcmp($a['begin'], $b['begin']));

        return array_values(array_filter(
            $reservations,
            fn(array $reservation): bool => $this->canAccessItem($reservation['reservationitems_id']),
        ));
    }

    /**
     * @param array<mixed> $filters
     */
    private function returnFirstReservation(array $filters): void
    {
        $reservations = $this->findReservations($filters);
        if ($reservations === []) {
            $this->messageNotfoundError();
        }

        $reservation = new Reservation();
        $reservation->getFromDB($reservations[0]['reservations_id']);
        $this->returnResponse($reservation->fields + [
            'links' => [
                ['rel' => 'ReservationItem', 'href' => self::$api_url . '/ReservationItem/' . $reservations[0]['reservationitems_id']],
                ['rel' => 'User', 'href' => self::$api_url . '/User/' . $reservations[0]['users_id']],
            ],
        ]);
    }

    /**
     * @param array<string, mixed> $additional_data
     *
     * @return array<string, mixed>
     */
    private function getReservationItemData(int $id, array $additional_data = []): array
    {
        $item = new ReservationItem();
        $item->getFromDB($id);
        $itemtype = PluginReservationValue::toString($item->fields['itemtype']);
        $items_id = PluginReservationValue::toInt($item->fields['items_id']);
        $entities_id = PluginReservationValue::toInt($item->fields['entities_id']);

        return $item->fields + $additional_data + [
            'links' => [
                ['rel' => 'Entity', 'href' => self::$api_url . '/Entity/' . $entities_id],
                ['rel' => $itemtype, 'href' => self::$api_url . '/' . $itemtype . '/' . $items_id],
            ],
        ];
    }

    private function canAccessItem(int $id): bool
    {
        $item = new ReservationItem();
        return $item->getFromDB($id)
            && Session::haveAccessToEntity(PluginReservationValue::toInt($item->fields['entities_id']), (bool) $item->fields['is_recursive']);
    }

    /**
     * Get the id given in the payload, or at the end of the URL
     */
    private function getId(): int
    {
        $input = (array) ($this->parameters['input'] ?? []);
        $id = filter_var($input['id'] ?? end($this->url_elements), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($id === false) {
            $this->missingParameterError('id');
        }
        return (int) $id;
    }

    /**
     * Get the id of the requested reservation item, once checked that the user can access it
     */
    private function getAccessibleItemId(): int
    {
        $id = $this->getId();
        if (!$this->canAccessItem($id)) {
            $this->messageNotfoundError();
        }
        return $id;
    }

    /**
     * @return array{string, string} begin and end dates
     */
    private function getPeriod(): array
    {
        return [$this->getDate('begin'), $this->getDate('end')];
    }

    private function getDate(string $name): string
    {
        $date = $this->parseDate($this->parameters[$name] ?? null);
        if ($date === null) {
            $this->missingParameterError($name);
        }
        return $date;
    }

    /**
     * Parse a date, whose time and seconds are optional
     */
    private function parseDate(mixed $value): ?string
    {
        if (!is_string($value)) {
            return null;
        }
        $value = str_replace('T', ' ', $value);
        foreach (['Y-m-d H:i:s', 'Y-m-d H:i', 'Y-m-d'] as $format) {
            try {
                $date = DateTime::createFromFormat('!' . $format, $value);
            } catch (ValueError) {
                // the value contains NUL bytes
                return null;
            }
            // dates such as 2026-02-31 are not valid
            if ($date !== false && $date->format($format) === $value) {
                return $date->format('Y-m-d H:i:s');
            }
        }
        return null;
    }

    private function missingParameterError(string $name): never
    {
        $this->returnError(__('missing params') . ' : ' . $name, 400, 'ERROR_METHOD_NOT_ALLOWED');
        throw new LogicException('returnError() ends the script');
    }

    private function resourceNotFoundError(): void
    {
        $this->returnError(__('resource not found'), 400, 'ERROR_RESOURCE_NOT_FOUND');
    }
}
