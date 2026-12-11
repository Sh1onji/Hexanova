<?php
/**
 * Booking submission (feature A) and tour package / slot inventory (features C + D).
 *
 * HOW SLOTS WORK (same model as the design paper and admin/passenger_delete.php):
 *   - A package has a slot capacity per departure:   package.max_group_size
 *   - Every departure (package_schedule) keeps what is left: available_slots  (0..capacity)
 *   - occupied = capacity - available_slots  =  travelers on that departure's pending/confirmed bookings
 *   - schedule_status 'full' is set automatically when available_slots reaches 0 and removed when a slot is freed.
 *   - package_status (active/inactive) is a SEPARATE switch: it hides/blocks the package, it never touches slots or bookings.
 *
 * OVERSELL PROTECTION: every write that changes slots runs in ONE transaction that first locks the departure row
 * (SELECT ... FOR UPDATE). Two customers booking the last slots at the same moment are therefore processed one
 * after the other; the second one sees the slots already gone and is refused. The slot UPDATE also carries
 * "available_slots >= n" as a last guard, and available_slots is UNSIGNED so it can never go negative.
 * Any failure rolls the whole transaction back, so a failed booking never reduces inventory.
 *
 * Prices are never taken from the browser: the rate comes from package.rate_per_night, the nights from the departure dates.
 */
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/security.php';
require_once __DIR__ . '/catalog.php';

const BOOKING_METHODS     = ['card', 'gcash', 'maya'];          // = payment.payment_method ENUM
const TRAVELER_TYPES      = ['adult', 'child', 'infant'];        // = booking_traveler.traveler_type ENUM
const ACTIVE_BOOKING_SQL  = "('pending', 'confirmed')";           // bookings that hold slots

/* =========================================================================================
 *  A) BOOKING SUBMISSION
 * ========================================================================================= */

/** HXN-XXXXXX, letters/digits without look-alikes (no 0/O, 1/I). Uniqueness is enforced by booking.booking_reference UNIQUE. */
function generate_booking_reference(): string
{
    $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    $ref = 'HXN-';
    for ($i = 0; $i < 6; $i++) {
        $ref .= $alphabet[random_int(0, strlen($alphabet) - 1)];
    }
    return $ref;
}

/** An active, not archived package (what a customer may book) or null. */
function find_active_package(int $id): ?array
{
    $stmt = db()->prepare(
        "SELECT pk.package_id, pk.package_name, pk.description, pk.image_path, pk.rate_per_night, n.nation_name
           FROM `package` pk JOIN nation n ON n.nation_id = pk.nation_id
          WHERE pk.package_id = :id AND pk.package_status = 'active' AND pk.deleted_at IS NULL"
    );
    $stmt->execute([':id' => $id]);
    return $stmt->fetch() ?: null;
}

/** Upcoming departures of a package that can still be booked (open + slots left). */
function bookable_departures(int $packageId): array
{
    $stmt = db()->prepare(
        "SELECT schedule_id, departure_date, return_date, DATEDIFF(return_date, departure_date) AS nights, available_slots
           FROM package_schedule
          WHERE package_id = :p AND schedule_status = 'open' AND available_slots > 0 AND departure_date >= CURDATE()
          ORDER BY departure_date"
    );
    $stmt->execute([':p' => $packageId]);
    return $stmt->fetchAll();
}

/**
 * Validates the booking form from $_POST (server side: browser checks can be bypassed).
 * Returns [clean values, list of error messages]. Prices/slots are NOT read from the form at all.
 */
function validate_booking_input(): array
{
    $errors = [];
    $c = [
        'package_id'  => post_int('package_id'),
        'schedule_id' => post_int('schedule_id'),
        'travelers'   => post_int('travelers'),
        'full_name'   => post_str('full_name', 60),
        'phone'       => normalize_phone(post_str('phone', 20)),
        'method'      => post_str('method', 10),
        'companions'  => [],
    ];

    if ($c['package_id'] < 1)  { $errors[] = 'Please choose a package.'; }
    if ($c['schedule_id'] < 1) { $errors[] = 'Please choose a departure date.'; }
    if ($c['travelers'] < 1 || $c['travelers'] > MAX_TRAVELERS_PER_BOOKING) {
        $errors[] = 'Number of travelers must be between 1 and ' . MAX_TRAVELERS_PER_BOOKING . '.';
    }
    if (!valid_name($c['full_name'])) {
        $errors[] = 'Please enter your full name (2-60 characters; letters, spaces, periods, hyphens, apostrophes).';
    }
    if (!valid_phone($c['phone'])) {
        $errors[] = 'Enter a valid mobile number, e.g., 09123456789 or +639123456789.';
    }
    if (!in_array($c['method'], BOOKING_METHODS, true)) {
        $errors[] = 'Please choose a payment method.';
    }

    // One name (+ type) for every traveler besides the lead booker. booking_traveler must hold one row per traveler.
    $raw = $_POST['companions'] ?? [];
    $raw = is_array($raw) ? array_values($raw) : [];
    $need = max(0, min($c['travelers'], MAX_TRAVELERS_PER_BOOKING) - 1);
    for ($i = 0; $i < $need; $i++) {
        $row  = is_array($raw[$i] ?? null) ? $raw[$i] : [];
        $name = is_string($row['name'] ?? null) ? trim(mb_substr($row['name'], 0, 60)) : '';
        $type = is_string($row['type'] ?? null) ? $row['type'] : 'adult';
        if (!valid_name($name)) {
            $errors[] = 'Please enter the full name of traveler ' . ($i + 2) . '.';
        }
        if (!in_array($type, TRAVELER_TYPES, true)) {
            $errors[] = 'Choose adult, child or infant for traveler ' . ($i + 2) . '.';
            $type = 'adult';
        }
        $c['companions'][] = ['name' => $name, 'type' => $type];
    }
    return [$c, $errors];
}

/**
 * Saves a booking. ONE transaction: lock departure -> verify package/slots -> insert booking, travelers, itemized line,
 * pending payment -> take the slots -> commit. Returns ['ok' => true, 'reference' => ..., 'booking_id' => ..., 'total' => ...]
 * or ['ok' => false, 'error' => 'message for the customer'] (nothing was saved and no slot was taken).
 * $c must come from validate_booking_input(); $leadId is the logged-in customer's traveler_id.
 */
function create_booking(int $leadId, array $c): array
{
    $pdo  = db();
    $fail = function (string $message) use ($pdo): array {
        if ($pdo->inTransaction()) { $pdo->rollBack(); }
        return ['ok' => false, 'error' => $message];
    };

    try {
        $pdo->beginTransaction();

        // 1) Lock the departure. From here until commit nobody else can change (or book) its slots.
        $sch = $pdo->prepare(
            'SELECT schedule_id, package_id, available_slots, schedule_status,
                    DATEDIFF(return_date, departure_date) AS nights, (departure_date >= CURDATE()) AS upcoming
               FROM package_schedule WHERE schedule_id = :s AND package_id = :p FOR UPDATE'
        );
        $sch->execute([':s' => $c['schedule_id'], ':p' => $c['package_id']]);
        $dep = $sch->fetch();
        if (!$dep) {
            return $fail('That departure does not exist for this package. Please pick another date.');
        }

        // 2) The package itself: price comes from here, and it must be active + not archived.
        $pk = $pdo->prepare('SELECT package_name, rate_per_night, package_status, deleted_at FROM `package` WHERE package_id = :p');
        $pk->execute([':p' => $c['package_id']]);
        $pkg = $pk->fetch();
        if (!$pkg || $pkg['package_status'] !== 'active' || $pkg['deleted_at'] !== null) {
            return $fail('This package is not open for booking.');
        }

        // 3) Slots. Every refusal below leaves the database untouched.
        $n = (int) $c['travelers'];
        if ($dep['schedule_status'] !== 'open' || !(int) $dep['upcoming']) {
            return $fail($dep['schedule_status'] === 'full'
                ? 'Sorry, this departure is fully booked.'
                : 'This departure is no longer open for booking.');
        }
        $left = (int) $dep['available_slots'];
        if ($left < 1) {
            return $fail('Sorry, this departure is fully booked.');
        }
        if ($n > $left) {
            return $fail('Only ' . $left . ' slot' . ($left === 1 ? ' is' : 's are') . ' left on this departure. Please reduce the number of travelers or choose another date.');
        }

        // 4) Money, in whole centavos (no floating point drift). Price = database rate x nights x travelers.
        $nights     = (int) $dep['nights'];
        $unitCents  = (int) round(((float) $pkg['rate_per_night']) * 100) * $nights;     // price per person
        $totalCents = $unitCents * $n;
        if ($nights < 1 || $unitCents < 1 || $totalCents > 9999999999) {
            return $fail('This package cannot be booked right now. Please contact us.');
        }
        $money = static fn(int $cents): string => number_format($cents / 100, 2, '.', '');

        // 5) The lead booker keeps their account email; name and mobile are confirmed on the form.
        $pdo->prepare('UPDATE traveler SET full_name = :n, phone_number = :p WHERE traveler_id = :id')
            ->execute([':n' => $c['full_name'], ':p' => $c['phone'], ':id' => $leadId]);

        // 6) Booking row with a unique reference (retry on the rare collision of the UNIQUE index).
        $ins = $pdo->prepare(
            "INSERT INTO booking (traveler_id, schedule_id, booking_reference, number_of_travelers, total_amount, booking_status, payment_deadline)
             VALUES (:t, :s, :r, :n, :a, 'pending', DATE_ADD(NOW(), INTERVAL :d DAY))"
        );
        $bookingId = 0;
        $ref = '';
        for ($try = 0; $try < 8 && !$bookingId; $try++) {
            $ref = generate_booking_reference();
            try {
                $ins->bindValue(':t', $leadId, PDO::PARAM_INT);
                $ins->bindValue(':s', $c['schedule_id'], PDO::PARAM_INT);
                $ins->bindValue(':r', $ref);
                $ins->bindValue(':n', $n, PDO::PARAM_INT);
                $ins->bindValue(':a', $money($totalCents));
                $ins->bindValue(':d', PAYMENT_WINDOW_DAYS, PDO::PARAM_INT);
                $ins->execute();
                $bookingId = (int) $pdo->lastInsertId();
            } catch (PDOException $ex) {
                if ((int) ($ex->errorInfo[1] ?? 0) !== 1062) { throw $ex; }   // 1062 = duplicate reference -> try another
            }
        }
        if (!$bookingId) {
            throw new RuntimeException('Could not generate a unique booking reference.');
        }

        // 7) One booking_traveler row per traveler (design paper: number_of_travelers = number of rows).
        $bt = $pdo->prepare('INSERT INTO booking_traveler (booking_id, traveler_id, traveler_type, passenger_status) VALUES (:b, :t, :ty, \'confirmed\')');
        $bt->execute([':b' => $bookingId, ':t' => $leadId, ':ty' => 'adult']);
        $newTraveler = $pdo->prepare('INSERT INTO traveler (full_name) VALUES (:n)');
        foreach ($c['companions'] as $comp) {
            $newTraveler->execute([':n' => $comp['name']]);
            $bt->execute([':b' => $bookingId, ':t' => (int) $pdo->lastInsertId(), ':ty' => $comp['type']]);
        }

        // 8) The itemized invoice line (same wording as the seed data) and the payment record (pending: no gateway yet).
        $pdo->prepare('INSERT INTO booking_item (booking_id, description, quantity, unit_price) VALUES (:b, :d, :q, :u)')
            ->execute([':b' => $bookingId, ':d' => $pkg['package_name'] . ' - ' . $nights . ' night' . ($nights === 1 ? '' : 's') . ' per traveler',
                       ':q' => $n, ':u' => $money($unitCents)]);
        $pdo->prepare("INSERT INTO payment (booking_id, payment_date, amount, payment_method, payment_status) VALUES (:b, NOW(), :a, :m, 'pending')")
            ->execute([':b' => $bookingId, ':a' => $money($totalCents), ':m' => $c['method']]);

        // 9) Take the slots. status is assigned BEFORE available_slots so it still sees the old value; the WHERE is the final guard.
        $take = $pdo->prepare(
            "UPDATE package_schedule
                SET schedule_status = IF(available_slots - :n1 = 0, 'full', schedule_status),
                    available_slots = available_slots - :n2
              WHERE schedule_id = :s AND schedule_status = 'open' AND available_slots >= :n3"
        );
        $take->execute([':n1' => $n, ':n2' => $n, ':s' => $c['schedule_id'], ':n3' => $n]);
        if ($take->rowCount() !== 1) {
            return $fail('Those slots were just taken by someone else. Please try again.');
        }

        $pdo->commit();
        return ['ok' => true, 'reference' => $ref, 'booking_id' => $bookingId, 'total' => $money($totalCents)];
    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) { $pdo->rollBack(); }
        error_log('create_booking failed: ' . $ex->getMessage());
        return ['ok' => false, 'error' => 'We could not save your booking, so nothing was reserved. Please try again.'];
    }
}

/** Everything the confirmation/invoice page prints, for one booking of THIS customer (never someone else's). */
function booking_invoice(string $reference, int $travelerId): ?array
{
    if (!preg_match('/^HXN-[A-Z0-9]{6}$/', $reference)) { return null; }
    $stmt = db()->prepare(
        "SELECT b.booking_id, b.booking_reference, b.booking_date, b.number_of_travelers, b.total_amount, b.booking_status, b.payment_deadline,
                ps.departure_date, ps.return_date, DATEDIFF(ps.return_date, ps.departure_date) AS nights,
                pk.package_name, pk.image_path, n.nation_name,
                t.full_name AS lead_name, t.email AS lead_email, t.phone_number AS lead_phone
           FROM booking b
           JOIN package_schedule ps ON ps.schedule_id = b.schedule_id
           JOIN `package` pk        ON pk.package_id  = ps.package_id
           JOIN nation n            ON n.nation_id    = pk.nation_id
           JOIN traveler t          ON t.traveler_id  = b.traveler_id
          WHERE b.booking_reference = :r AND b.traveler_id = :t"
    );
    $stmt->execute([':r' => $reference, ':t' => $travelerId]);
    $booking = $stmt->fetch();
    if (!$booking) { return null; }

    $items = db()->prepare('SELECT description, quantity, unit_price FROM booking_item WHERE booking_id = :b ORDER BY item_id');
    $items->execute([':b' => $booking['booking_id']]);
    $trav = db()->prepare(
        'SELECT t.full_name, bt.traveler_type, (t.traveler_id = :lead) AS is_lead
           FROM booking_traveler bt JOIN traveler t ON t.traveler_id = bt.traveler_id
          WHERE bt.booking_id = :b ORDER BY bt.booking_traveler_id'
    );
    $trav->execute([':lead' => $travelerId, ':b' => $booking['booking_id']]);
    $pay = db()->prepare('SELECT payment_method, payment_status, amount FROM payment WHERE booking_id = :b ORDER BY payment_id LIMIT 1');
    $pay->execute([':b' => $booking['booking_id']]);

    return ['booking' => $booking, 'items' => $items->fetchAll(), 'travelers' => $trav->fetchAll(), 'payment' => $pay->fetch() ?: null];
}

/* =========================================================================================
 *  C) ADMIN: TOUR PACKAGES + SLOT INVENTORY
 * ========================================================================================= */

/** Reads and validates the package form. Returns [clean values, errors]. $editId = package being edited (null = new). */
function package_form_from_post(?int $editId): array
{
    $errors = [];
    $c = [
        'nation_id'      => post_int('nation_id'),
        'package_name'   => post_str('package_name', 100),
        'description'    => post_str('description', 2000),
        'image_path'     => post_str('image_path', 255),
        'rate_per_night' => str_replace(',', '', post_str('rate_per_night', 12)),
        'max_group_size' => post_str('max_group_size', 4),
        'package_status' => post_str('package_status', 10),
        'dep_date'       => post_str('dep_date', 10),
        'nights'         => post_str('nights', 3),
    ];

    $nat = db()->prepare('SELECT 1 FROM nation WHERE nation_id = :n');
    $nat->execute([':n' => $c['nation_id']]);
    if (!$nat->fetchColumn()) { $errors[] = 'Choose a destination (nation) from the list.'; }

    if (mb_strlen($c['package_name']) < 2 || !preg_match("/^[\\p{L}\\p{N}][\\p{L}\\p{N} .,'&()!:+\\-]*$/u", $c['package_name'])) {
        $errors[] = 'Package name must be 2-100 characters (letters, numbers, spaces and . , \' & ( ) ! : + -).';
    } elseif (!$errors) {
        $dup = db()->prepare('SELECT 1 FROM `package` WHERE nation_id = :n AND package_name = :p AND package_id <> :id LIMIT 1');
        $dup->execute([':n' => $c['nation_id'], ':p' => $c['package_name'], ':id' => $editId ?? 0]);
        if ($dup->fetchColumn()) { $errors[] = 'That nation already has a package with this name.'; }
    }
    if (mb_strlen($c['description']) < 10) { $errors[] = 'Please write a description of at least 10 characters.'; }

    if (!preg_match('/^\d{1,6}(\.\d{1,2})?$/', $c['rate_per_night']) || (float) $c['rate_per_night'] <= 0 || (float) $c['rate_per_night'] > 100000) {
        $errors[] = 'Price per person per night must be a number above 0 and at most 100,000.00.';
    }
    if (!ctype_digit($c['max_group_size']) || (int) $c['max_group_size'] < 1 || (int) $c['max_group_size'] > PACKAGE_MAX_SLOTS) {
        $errors[] = 'Slot capacity must be a whole number from 1 to ' . PACKAGE_MAX_SLOTS . '.';
    }
    if (!in_array($c['package_status'], ['active', 'inactive'], true)) {
        $errors[] = 'Choose a package status.';
    }
    if ($c['image_path'] !== '' && !in_array($c['image_path'], package_image_choices(), true)) {
        $errors[] = 'Choose a picture from the list.';
    }
    if ($editId === null && $c['dep_date'] !== '') {            // optional first departure when creating
        if (!valid_date($c['dep_date']) || $c['dep_date'] <= date('Y-m-d')) {
            $errors[] = 'The first departure date must be a valid date after today.';
        }
        if (!ctype_digit($c['nights']) || (int) $c['nights'] < 1 || (int) $c['nights'] > 30) {
            $errors[] = 'Nights must be a whole number from 1 to 30.';
        }
    }
    return [$c, $errors];
}

/** Creates a package (+ optionally its first open departure) in one transaction. Returns the new package_id. */
function create_package(array $c): int
{
    $pdo = db();
    try {
        $pdo->beginTransaction();
        $pdo->prepare('INSERT INTO `package` (nation_id, package_name, description, image_path, rate_per_night, max_group_size, package_status)
                       VALUES (:n, :name, :d, :img, :r, :cap, :st)')
            ->execute([':n' => $c['nation_id'], ':name' => $c['package_name'], ':d' => $c['description'],
                       ':img' => $c['image_path'] === '' ? null : $c['image_path'], ':r' => $c['rate_per_night'],
                       ':cap' => (int) $c['max_group_size'], ':st' => $c['package_status']]);
        $id = (int) $pdo->lastInsertId();
        if ($c['dep_date'] !== '') {
            $pdo->prepare("INSERT INTO package_schedule (package_id, departure_date, return_date, available_slots, schedule_status)
                           VALUES (:p, :d, DATE_ADD(:d2, INTERVAL :n DAY), :slots, 'open')")
                ->execute([':p' => $id, ':d' => $c['dep_date'], ':d2' => $c['dep_date'], ':n' => (int) $c['nights'], ':slots' => (int) $c['max_group_size']]);
        }
        $pdo->commit();
        return $id;
    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) { $pdo->rollBack(); }
        throw $ex;
    }
}

/**
 * Updates a package. Changing the slot capacity re-balances every UPCOMING departure:
 *     available_slots = new capacity - already occupied
 * and is refused if any departure already has more travelers booked than the new capacity (no negative slots,
 * no overselling). Existing bookings keep the price they were made at (booking.total_amount is stored).
 * Returns null on success or an error message.
 */
function update_package(int $id, array $c): ?string
{
    $pdo = db();
    try {
        $pdo->beginTransaction();
        $cur = $pdo->prepare('SELECT max_group_size, deleted_at FROM `package` WHERE package_id = :id FOR UPDATE');
        $cur->execute([':id' => $id]);
        $old = $cur->fetch();
        if (!$old)                       { $pdo->rollBack(); return 'That package no longer exists.'; }
        if ($old['deleted_at'] !== null) { $pdo->rollBack(); return 'This package is archived. Restore it before editing.'; }

        // lock the upcoming departures (waits for any booking that is saving right now), then re-balance them
        $locked = $pdo->prepare("SELECT schedule_id, departure_date, available_slots, schedule_status FROM package_schedule
                                  WHERE package_id = :id AND departure_date >= CURDATE() AND schedule_status <> 'cancelled'
                                  ORDER BY schedule_id FOR UPDATE");
        $locked->execute([':id' => $id]);
        $newCap = (int) $c['max_group_size'];
        $oldCap = (int) $old['max_group_size'];
        $plan   = [];
        foreach ($locked->fetchAll() as $dep) {
            $occupied = max(0, $oldCap - (int) $dep['available_slots']);
            if ($occupied > $newCap) {
                $pdo->rollBack();
                return 'Capacity cannot be lowered to ' . $newCap . ': the ' . pretty_date($dep['departure_date']) . ' departure already has ' . $occupied . ' traveler(s) booked.';
            }
            $plan[] = [$dep['schedule_id'], $newCap - $occupied, $dep['schedule_status']];
        }

        $pdo->prepare('UPDATE `package` SET nation_id = :n, package_name = :name, description = :d, image_path = :img,
                              rate_per_night = :r, max_group_size = :cap, package_status = :st WHERE package_id = :id')
            ->execute([':n' => $c['nation_id'], ':name' => $c['package_name'], ':d' => $c['description'],
                       ':img' => $c['image_path'] === '' ? null : $c['image_path'], ':r' => $c['rate_per_night'],
                       ':cap' => $newCap, ':st' => $c['package_status'], ':id' => $id]);

        $upd = $pdo->prepare('UPDATE package_schedule SET available_slots = :a, schedule_status = :s WHERE schedule_id = :id');
        foreach ($plan as [$sid, $avail, $status]) {
            if (in_array($status, ['open', 'full'], true)) { $status = $avail === 0 ? 'full' : 'open'; }   // closed stays closed
            $upd->execute([':a' => $avail, ':s' => $status, ':id' => $sid]);
        }
        $pdo->commit();
        return null;
    } catch (PDOException $ex) {
        if ($pdo->inTransaction()) { $pdo->rollBack(); }
        error_log('update_package failed: ' . $ex->getMessage());
        return 'Could not save the package. Nothing was changed.';
    }
}

/** 'activate' | 'deactivate' | 'restore'. Only the status flag changes: bookings and slots are never touched. */
function set_package_status(int $id, string $action): ?string
{
    if ($action === 'restore') {                       // un-archive; comes back inactive so the admin decides when it goes live
        $stmt = db()->prepare('UPDATE `package` SET deleted_at = NULL, package_status = \'inactive\' WHERE package_id = :id AND deleted_at IS NOT NULL');
    } elseif ($action === 'activate' || $action === 'deactivate') {
        $stmt = db()->prepare('UPDATE `package` SET package_status = :st WHERE package_id = :id AND deleted_at IS NULL');
        $stmt->bindValue(':st', $action === 'activate' ? 'active' : 'inactive');
    } else {
        return 'Unknown action.';
    }
    $stmt->bindValue(':id', $id, PDO::PARAM_INT);
    $stmt->execute();
    return $stmt->rowCount() === 1 ? null : 'Nothing to change (the package is already in that state, or is archived).';
}

/**
 * Delete strategy: a package nobody ever booked is really deleted (its empty departures go with it, ON DELETE CASCADE).
 * A package with ANY booking history is only ARCHIVED (inactive + deleted_at), because a hard delete would orphan
 * booking, payment and passenger records. Returns ['result' => 'deleted'|'archived'|'missing'|'already_archived'].
 */
function delete_or_archive_package(int $id): array
{
    $pdo = db();
    try {
        $pdo->beginTransaction();
        $lock = $pdo->prepare('SELECT package_name, deleted_at FROM `package` WHERE package_id = :id FOR UPDATE');
        $lock->execute([':id' => $id]);
        $pkg = $lock->fetch();
        if (!$pkg) { $pdo->rollBack(); return ['result' => 'missing']; }
        if ($pkg['deleted_at'] !== null) { $pdo->rollBack(); return ['result' => 'already_archived', 'name' => $pkg['package_name']]; }

        // lock its departures first so a booking that is being saved right now is finished (and counted) before we decide
        $pdo->prepare('SELECT schedule_id FROM package_schedule WHERE package_id = :id FOR UPDATE')->execute([':id' => $id]);
        $cnt = $pdo->prepare('SELECT COUNT(*) FROM booking b JOIN package_schedule ps ON ps.schedule_id = b.schedule_id WHERE ps.package_id = :id');
        $cnt->execute([':id' => $id]);
        $bookings = (int) $cnt->fetchColumn();

        if ($bookings === 0) {
            $pdo->prepare('DELETE FROM `package` WHERE package_id = :id')->execute([':id' => $id]);
            $pdo->commit();
            return ['result' => 'deleted', 'name' => $pkg['package_name']];
        }
        $pdo->prepare("UPDATE `package` SET package_status = 'inactive', deleted_at = NOW() WHERE package_id = :id")->execute([':id' => $id]);
        $pdo->commit();
        return ['result' => 'archived', 'name' => $pkg['package_name'], 'bookings' => $bookings];
    } catch (PDOException $ex) {
        if ($pdo->inTransaction()) { $pdo->rollBack(); }
        throw $ex;
    }
}

/* ----- departures (the "slot inventory" rows) ----- */

/** Adds an open departure with the package's full capacity. Returns null or an error message. */
function add_departure(int $packageId, string $depDate, int $nights): ?string
{
    if (!valid_date($depDate) || $depDate <= date('Y-m-d')) { return 'The departure date must be a valid date after today.'; }
    if ($nights < 1 || $nights > 30)                         { return 'Nights must be a whole number from 1 to 30.'; }
    $pdo = db();
    try {
        $pdo->beginTransaction();
        $pk = $pdo->prepare('SELECT max_group_size, deleted_at FROM `package` WHERE package_id = :id FOR UPDATE');
        $pk->execute([':id' => $packageId]);
        $row = $pk->fetch();
        if (!$row || $row['deleted_at'] !== null) { $pdo->rollBack(); return 'That package is not available for editing.'; }
        $pdo->prepare("INSERT INTO package_schedule (package_id, departure_date, return_date, available_slots, schedule_status)
                       VALUES (:p, :d, DATE_ADD(:d2, INTERVAL :n DAY), :slots, 'open')")
            ->execute([':p' => $packageId, ':d' => $depDate, ':d2' => $depDate, ':n' => $nights, ':slots' => (int) $row['max_group_size']]);
        $pdo->commit();
        return null;
    } catch (PDOException $ex) {
        if ($pdo->inTransaction()) { $pdo->rollBack(); }
        if ($ex->getCode() === '23000') { return 'This package already has a departure on that date.'; }
        error_log('add_departure failed: ' . $ex->getMessage());
        return 'Could not add the departure.';
    }
}

/** Deletes a departure that nobody has booked. A departure with booking history is kept: close it instead. */
function delete_departure(int $packageId, int $scheduleId): ?string
{
    $pdo = db();
    try {
        $pdo->beginTransaction();
        $lock = $pdo->prepare('SELECT schedule_id FROM package_schedule WHERE schedule_id = :s AND package_id = :p FOR UPDATE');
        $lock->execute([':s' => $scheduleId, ':p' => $packageId]);
        if (!$lock->fetch()) { $pdo->rollBack(); return 'That departure no longer exists.'; }
        $cnt = $pdo->prepare('SELECT COUNT(*) FROM booking WHERE schedule_id = :s');
        $cnt->execute([':s' => $scheduleId]);
        if ((int) $cnt->fetchColumn() > 0) {
            $pdo->rollBack();
            return 'This departure has booking history, so it cannot be deleted. Close it instead to stop new bookings.';
        }
        $pdo->prepare('DELETE FROM package_schedule WHERE schedule_id = :s')->execute([':s' => $scheduleId]);
        $pdo->commit();
        return null;
    } catch (PDOException $ex) {
        if ($pdo->inTransaction()) { $pdo->rollBack(); }
        error_log('delete_departure failed: ' . $ex->getMessage());
        return 'Could not delete the departure.';
    }
}

/** 'close' (stop new bookings, keep everything else) or 'reopen'. Slots and existing bookings are untouched. */
function set_departure_status(int $packageId, int $scheduleId, string $action): ?string
{
    if (!in_array($action, ['close', 'reopen'], true)) { return 'Unknown action.'; }
    $pdo = db();
    try {
        $pdo->beginTransaction();
        $lock = $pdo->prepare('SELECT available_slots, schedule_status FROM package_schedule WHERE schedule_id = :s AND package_id = :p FOR UPDATE');
        $lock->execute([':s' => $scheduleId, ':p' => $packageId]);
        $dep = $lock->fetch();
        if (!$dep) { $pdo->rollBack(); return 'That departure no longer exists.'; }
        if ($dep['schedule_status'] === 'cancelled') { $pdo->rollBack(); return 'A cancelled departure cannot be changed here.'; }
        if ($action === 'close') {
            $new = 'closed';
        } else {
            $new = (int) $dep['available_slots'] > 0 ? 'open' : 'full';
        }
        $pdo->prepare('UPDATE package_schedule SET schedule_status = :st WHERE schedule_id = :s')->execute([':st' => $new, ':s' => $scheduleId]);
        $pdo->commit();
        return null;
    } catch (PDOException $ex) {
        if ($pdo->inTransaction()) { $pdo->rollBack(); }
        error_log('set_departure_status failed: ' . $ex->getMessage());
        return 'Could not change the departure.';
    }
}
