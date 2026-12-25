<?php

declare(strict_types=1);

return [
    'statuses' => [
        'waiting' => 'On the waitlist',
        'offered' => 'A spot is waiting for your confirmation',
        'booked' => 'You booked the spot',
        'booked_by_admin' => 'The studio booked the spot for you',
        'booked_directly' => 'You booked this class directly',
        'left' => 'You left the waitlist',
        'removed' => 'The studio removed you from the waitlist',
        'declined' => 'You declined the offered spot',
        'offer_expired' => 'Your confirmation time ran out',
        'skipped_ineligible' => 'You had no active credits when your turn came',
        'closed_no_vacancy' => 'The class started and no spot opened',
        'closed_seat_to_other' => 'A spot opened but went to another member',
        'closed_session_cancelled' => 'The class was cancelled',
        'closed_account' => 'Your account was closed',
    ],

    // Whether a session's waitlist takes new clients (WaitlistSessionStateEnum). Shown to clients
    // (join refused) and to staff (the waitlist of a class in the schedule), so worded for both.
    'states' => [
        'open' => 'This class is full. Clients can join its waitlist.',
        'free_spots' => '{1} This class still has 1 free spot, so it can be booked directly. The waitlist opens when the class is full.|[2,*] This class still has :count free spots, so it can be booked directly. The waitlist opens when the class is full.',
        'free_spots_with_queue' => '{1} This class has 1 free spot and :waiting client(s) waiting. Offer the spot to the waiting clients in order, top of the list first, before booking anyone else.|[2,*] This class has :count free spots and :waiting client(s) waiting. Offer the spots to the waiting clients in order, top of the list first, before booking anyone else.',
        'started' => 'This class has already started or finished. Its waitlist is closed.',
        'cancelled' => 'This class session was cancelled. Its waitlist is closed.',
        'class_inactive' => 'This class is deactivated or deleted. Its waitlist is closed.',
        'no_capacity' => 'This class session has no spots, so it has no waitlist.',
        'join_window_closed' => 'The waitlist closes 24 hours before the class.',
        'not_found' => 'This class session was not found.',
    ],

    // Client-facing refusals (API), keyed by ErrorCodeEnum.
    'errors' => [
        'ALREADY_ON_WAITLIST' => 'You are already on the waitlist for this class.',
        'WAITLIST_LIMIT_REACHED' => 'You are on the most waitlists allowed at the same time. Leave one to join another.',
        'WAITLIST_ENTRY_CLOSED' => 'This waitlist entry is already closed.',
        'WAITLIST_ENTRY_NOT_FOUND' => 'Waitlist entry not found.',
        'ALREADY_RESERVED' => 'You already have a booking for this class.',
        'NO_ACTIVE_BOOKING' => 'You need an active package with credits to join a waitlist.',
        'FROZEN_USER' => 'Your account is frozen.',
        'DEACTIVATED_USER' => 'Your account is deactivated.',
        'OPERATION_NOT_ALLOWED' => 'Only clients can join a waitlist.',
        'WAITLIST_NO_PENDING_OFFER' => 'There is no spot offer waiting for your answer.',
        'WAITLIST_OFFER_EXPIRED' => 'The time to confirm this spot has run out.',
        'WAITLIST_NO_FREE_SPOT' => 'This class has no free spot to assign.',
        'WAITLIST_FULL' => 'This class\'s waitlist is full. You cannot join it right now.',
        'WAITLIST_TIME_CONFLICT' => 'You are already on the waitlist for :class (:time), which overlaps this class. Switch to this class instead?',
        'LOGIN_REQUIRED' => 'Sign in to join this waitlist.',
    ],

    'notifications' => [
        'waitlist_offer' => ['title' => 'A class spot is available', 'message' => 'Accept your waitlist offer before it expires.'],
        'waitlist_offer_expired' => ['title' => 'Your class offer expired', 'message' => 'The time to accept this waitlist offer has ended.'],
        'waitlist_booked' => ['title' => 'Your class spot is booked', 'message' => 'Your waitlist offer was accepted and the class is booked.'],
        'waitlist_offer_withdrawn' => ['title' => 'Your class offer was withdrawn', 'message' => 'The free spot was taken by the studio. You remain in your place in the waitlist.'],
        'waitlist_removed' => ['title' => 'Waitlist update', 'message' => 'The studio removed you from a class waitlist.'],
        'waitlist_closed' => ['title' => 'Waitlist closed', 'message' => 'This class waitlist has closed.'],
    ],

    'admin' => [
        'statuses' => [
            'waiting' => 'Waiting',
            'offered' => 'Spot offered',
            'booked' => 'Booked (accepted offer)',
            'booked_by_admin' => 'Booked by staff',
            'booked_directly' => 'Booked directly',
            'left' => 'Left by the client',
            'removed' => 'Removed by staff',
            'declined' => 'Offer declined',
            'offer_expired' => 'Offer expired',
            'skipped_ineligible' => 'Skipped: no active credits',
            'closed_no_vacancy' => 'Closed: no spot opened',
            'closed_seat_to_other' => 'Closed: spot went to another client',
            'closed_session_cancelled' => 'Class cancelled',
            'closed_account' => 'Account closed',
        ],
        'urgent_title' => 'Urgent: a spot opened close to class time',
        'urgent_body' => ':class on :date at :time has a free spot and :waiting client(s) waiting. There is not enough time for automatic offers: contact them and book the spot.',
        'open_schedule' => 'Open the schedule',
        'remove' => 'Remove',
        'remove_confirm' => 'Remove this client from the waitlist?',
        // Refusals shown to staff in the schedule, keyed by ErrorCodeEnum.
        'errors' => [
            'ALREADY_ON_WAITLIST' => 'This client is already on the waitlist for this class.',
            'WAITLIST_LIMIT_REACHED' => 'This client is already on the most waitlists allowed at the same time. The limit is in App Settings.',
            'WAITLIST_ENTRY_CLOSED' => 'This client is no longer on the waitlist. The list has been refreshed.',
            'WAITLIST_ENTRY_NOT_FOUND' => 'This waitlist entry was not found. The list has been refreshed.',
            'ALREADY_RESERVED' => 'This client already has a booking for this class.',
            'NO_ACTIVE_BOOKING' => 'This client has no active package with credits. Renew or sell a package first.',
            'FROZEN_USER' => 'This client\'s account is frozen. Unfreeze it first.',
            'DEACTIVATED_USER' => 'This client\'s account is deactivated.',
            'OPERATION_NOT_ALLOWED' => 'Only clients can be added to a waitlist, not staff accounts.',
            'WAITLIST_NO_PENDING_OFFER' => 'This client has no pending spot offer.',
            'WAITLIST_OFFER_EXPIRED' => 'This client\'s spot offer has expired.',
            'WAITLIST_NO_FREE_SPOT' => 'This class has no free spot to assign. Free a spot or raise the capacity first.',
            'WAITLIST_FULL' => 'This class\'s waitlist is full (it holds as many clients as the class has spots).',
            'WAITLIST_TIME_CONFLICT' => 'This client is already on the waitlist for :class (:time), which overlaps this class. Replace that entry?',
        ],
        'assign_confirm' => 'Book the free spot for this client? One credit is used from their active package.',
        'assigned' => 'The spot was booked for the client.',
        'no_eligible' => 'No client on this waitlist has an active package with credits.',
    ],
];
