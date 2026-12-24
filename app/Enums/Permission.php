<?php

namespace App\Enums;

/**
 * Every permission the software knows about.
 *
 * To add one, add a case here and check it in a policy. The database copy is
 * refreshed by RolesAndPermissionsSeeder, which runs on every deployment.
 */
enum Permission: string
{
    case ViewHouseholds = 'households.view';
    case ManageHouseholds = 'households.manage';
    case ViewTags = 'tags.view';
    case PrintTags = 'tags.print';
    case ReceiveDonations = 'donations.receive';
    case MarkBagsReady = 'bags.mark-ready';
    case RunPickup = 'pickup.run';
    case ViewWarehouseDisplay = 'warehouse-display.view';
    case ViewWaitingRoomDisplay = 'waiting-room-display.view';
    case ManageWaitingRoomVideos = 'waiting-room-videos.manage';
    case ViewSeasonReport = 'season-report.view';
    case ViewProgramYears = 'program-years.view';
    case ManageProgramYears = 'program-years.manage';
    case ViewLocations = 'locations.view';
    case ManageLocations = 'locations.manage';
    case ManageUsers = 'users.manage';

    public function label(): string
    {
        return match ($this) {
            self::ViewHouseholds => 'See households',
            self::ManageHouseholds => 'Register and change households',
            self::ViewTags => 'See tags',
            self::PrintTags => 'Print tags',
            self::ReceiveDonations => 'Receive donations',
            self::MarkBagsReady => 'Mark bags ready',
            self::RunPickup => 'Work on pickup day',
            self::ViewWarehouseDisplay => 'See the warehouse display',
            self::ViewWaitingRoomDisplay => 'See the waiting room display',
            self::ManageWaitingRoomVideos => 'Change the waiting room videos',
            self::ViewSeasonReport => 'See the season report',
            self::ViewProgramYears => 'See program years',
            self::ManageProgramYears => 'Set up and change program years',
            self::ViewLocations => 'See locations',
            self::ManageLocations => 'Add and change locations',
            self::ManageUsers => 'Add and change user accounts',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::ViewHouseholds => 'Look at names, addresses, children and wishes, including earlier years.',
            self::ManageHouseholds => 'Interview households, and edit this year\'s registrations.',
            self::ViewTags => 'Look at tags and the print log. Tags show no names.',
            self::PrintTags => 'Print and reprint tags, choose where they go, and set the paper measurements. Bag tags also need access to households.',
            self::ReceiveDonations => 'Scan gift tags as gifts come back, and mark them complete or needing a reprint. Scan the tags left over at a location. Shows no names.',
            self::MarkBagsReady => 'Scan bag tags, see which gifts are missing, and confirm substitutes. Shows wishes, but no names.',
            self::RunPickup => 'Check households in when they arrive, call them up, check their ID, give gift cards, and mark bags as picked up. This shows names, phone numbers, appointment times and household sizes, but not the rest of the registration.',
            self::ViewWarehouseDisplay => 'Open the pickup day screen with the numbers of the bags to get. It shows no names.',
            self::ViewWaitingRoomDisplay => 'Open the pickup day screen with the names and numbers of the households that have been called.',
            self::ManageWaitingRoomVideos => 'Upload, order and delete the videos that play on the waiting room display.',
            self::ViewSeasonReport => 'See how many households were served and how many tags came back, for every year. Shows totals only, no names.',
            self::ViewProgramYears => 'Look at the deadlines, pickup days and locations for each year.',
            self::ManageProgramYears => 'Run the new year setup and edit its dates.',
            self::ViewLocations => 'Look at store addresses and contacts.',
            self::ManageLocations => 'Add stores, edit their details, or mark them inactive.',
            self::ManageUsers => 'Create accounts and reset passwords, for people with no more access than their own.',
        };
    }

    /** @return array<string, string> */
    public static function labels(): array
    {
        return array_column(array_map(fn (self $case) => [$case->value, $case->label()], self::cases()), 1, 0);
    }

    /** @return array<string, string> */
    public static function descriptions(): array
    {
        return array_column(array_map(fn (self $case) => [$case->value, $case->description()], self::cases()), 1, 0);
    }
}
