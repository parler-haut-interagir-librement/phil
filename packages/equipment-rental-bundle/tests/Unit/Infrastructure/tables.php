<?php

declare(strict_types=1);

/*
 * The nine tables with the prefix `r_`: the primary key, the columns, the indexes.
 */
return [
    'r_equipment' => [
        'id',
        [
            'id string(128) binary',
            'name string(200)',
            'preparation_minutes integer',
            'turnaround_minutes integer',
            'set_aside integer',
            'currency string(3) binary null',
            'deposit bigint null',
            'late_amount bigint null',
            'late_every integer null',
            'late_grace integer null',
            'late_maximum bigint null',
        ],
        [],
    ],
    'r_equipment_item' => [
        'equipment, position',
        [
            'equipment string(128) binary',
            'position integer',
            'item string(128) binary',
        ],
        [
            'r_equipment_item_item unique (item)',
        ],
    ],
    'r_kit' => [
        'id',
        [
            'id string(128) binary',
            'name string(200)',
        ],
        [],
    ],
    'r_kit_part' => [
        'kit, position',
        [
            'kit string(128) binary',
            'position integer',
            'equipment string(128) binary',
            'quantity integer',
        ],
        [],
    ],
    'r_accessory' => [
        'resource, position',
        [
            'resource string(128) binary',
            'position integer',
            'equipment string(128) binary',
            'quantity integer',
            'required smallint',
        ],
        [],
    ],
    'r_rental' => [
        'id',
        [
            'id string(128) binary',
            'holder string(128) binary',
            'starts_at bigint',
            'ends_at bigint',
            'status string(16) binary',
            'created_at bigint',
            'hold_expires_at bigint null',
            'reference string(128) binary null',
            'deposit_reference string(255) binary null',
            'handed_over_at bigint null',
            'closed_at bigint null',
            'currency string(3) binary null',
            'settled_deposit bigint null',
            'settled_late_fee bigint null',
            'settled_damages bigint null',
            'settled_collected smallint null',
            'is_settled smallint',
            'forget_holder smallint',
        ],
        [
            'r_rental_start regular (status, starts_at)',
            'r_rental_end regular (status, ends_at)',
            'r_rental_hold regular (status, hold_expires_at)',
            'r_rental_settled regular (is_settled, closed_at)',
            'r_rental_reference regular (reference, created_at)',
            'r_rental_holder regular (holder, starts_at)',
            'r_rental_forget regular (forget_holder, is_settled)',
        ],
    ],
    'r_rental_line' => [
        'rental, position',
        [
            'rental string(128) binary',
            'position integer',
            'equipment string(128) binary',
            'quantity integer',
            'deposit bigint null',
            'late_amount bigint null',
            'late_every integer null',
            'late_grace integer null',
            'late_maximum bigint null',
            'occupies_from bigint null',
            'occupies_until bigint null',
        ],
        [
            'r_rental_line_occupied regular (equipment, occupies_until, occupies_from)',
        ],
    ],
    'r_handed_piece' => [
        'rental, position',
        [
            'rental string(128) binary',
            'position integer',
            'equipment string(128) binary',
            'item string(128) binary',
            'quantity integer',
            'note string(1000) null',
            'photos json',
        ],
        [],
    ],
    'r_returned_piece' => [
        'rental, position',
        [
            'rental string(128) binary',
            'position integer',
            'equipment string(128) binary',
            'item string(128) binary',
            'quantity integer',
            'note string(1000) null',
            'photos json',
            'item_condition string(16) binary',
            'returned_at bigint',
        ],
        [],
    ],
];
