# EventHub

EventHub is a browser-based event management system built for XAMPP. It provides separate participant and organizer experiences, with event discovery, ticketing, payments, attendance, feedback, notifications, wishlists, reports, exports, and printable tickets.

The application is implemented with server-rendered PHP and MySQLi. It uses MySQL/MariaDB for persistence and vanilla HTML, CSS, and JavaScript for the interface.

## Table of Contents

- [System Features](#system-features)
- [User Roles](#user-roles)
- [Organizer Workflows](#organizer-workflows)
- [Participant Workflows](#participant-workflows)
- [System Behavior](#system-behavior)
- [Project Structure](#project-structure)
- [Technology Stack](#technology-stack)
- [Requirements](#requirements)
- [Installation](#installation)
- [Configuration](#configuration)
- [Database](#database)
- [Running the Application](#running-the-application)
- [Application Routes](#application-routes)
- [Ticket and Payment Lifecycle](#ticket-and-payment-lifecycle)
- [Exports and Printing](#exports-and-printing)
- [Security and Access Control](#security-and-access-control)
- [Known Integrations and Limitations](#known-integrations-and-limitations)
- [Troubleshooting](#troubleshooting)

## System Features

- Public EventHub landing page
- Participant registration, login, logout, and profile management
- Organizer registration, login, logout, and profile management
- Role-based dashboards
- Event creation, editing, deletion, search, filtering, and categorization
- Event stickers and custom labels
- Ticket types with prices and inventory limits
- Ticket purchase and reservation
- Participant ticket management and cancellation
- Payment status and refund recording
- Participant check-in and undo check-in
- Event registration and attendance tracking
- Wishlist with add/remove actions and bulk clearing
- Participant feedback and five-star ratings
- Organizer feedback viewing, filtering, deletion, and printing
- Participant notifications
- Organizer notification creation and deletion
- Weekly event views
- Revenue, earnings, and ticket analytics
- CSV exports for earnings, ticket lists, and participant lists
- Browser-printable and optionally Dompdf-generated QR tickets

## User Roles

### Public visitor

The public landing page introduces the system and provides links to organizer and participant registration/login.

### Participant

Participants can discover and filter events, view event details, save events to a wishlist, buy or reserve tickets, view their events and tickets, cancel eligible tickets, submit feedback, read notifications, and manage their profile.

### Organizer

Organizers can create and manage events, organize event categories and stickers, configure ticket types and inventory, sell and cancel tickets, track participants and attendance, send notifications, review feedback, view weekly schedules, and analyze revenue.

### Database admin role

The database includes `admins` and `auditlogs` tables, but this repository does not contain an implemented administrator panel or administrator login in the PHP application.

## Organizer Workflows

### Account and profile

- Register with organizer name, email, contact number, and password
- Log in with email and password
- Redirect to the dashboard after login
- Change profile details and password
- Log out and end the session

Passwords are stored with PHP password hashing and verified with `password_verify()`.

### Event management

- Create events with name, description, date, start time, end time, and location
- Add or reuse categories while creating an event
- Attach categories to events
- Attach stickers to events
- View owned events
- Search events by name or location
- Filter owned events by all, upcoming, or past status
- Edit event details
- Delete events after ownership verification
- Open event-specific ticket, participant, sticker, feedback, and notification views

### Ticket and sales management

- Add ticket types to an event
- Set ticket name, price, total quantity, and description
- Edit existing ticket types
- Prevent a quantity from being reduced below the number already sold
- Delete unused ticket types
- Sell a ticket directly to a participant
- Track quantity sold and remaining inventory
- Update a ticket status to paid, cancelled, or used
- Record cash, card, GCash, PayMaya, bank, or other payment methods
- Record payment references
- Record negative refunded payment entries when tickets are cancelled
- Mark tickets as used during check-in
- Undo a check-in and return a used ticket to paid status

### Participants and attendance

- View participants registered for an event
- Search by name, email, or contact number
- Filter by ticket status
- View ticket count and total spending per participant
- Perform manual check-in
- Undo manual check-in
- Export the participant list as CSV

### Feedback and notifications

- View feedback for owned events
- Search feedback and participant names
- Filter by event, rating, and date range
- View average rating and rating distribution
- Delete feedback with organizer ownership verification
- Print feedback reports
- Send a notification message to participants registered for an event
- View recently sent notifications
- Delete sent notifications

### Analytics and reporting

- Dashboard totals for owned events, participants, ticket records, earnings, and average rating
- Events scheduled in the current week
- Upcoming owned events
- Revenue trends for the latest six or twelve months
- Top ticket types by revenue
- Earnings summary with date range filtering
- Gross revenue, net revenue, ticket counts, and refunds
- Per-event and per-ticket-type earnings
- Quick CSV exports

## Participant Workflows

### Account and profile

- Register with first name, last name, contact number, email, and password
- Log in with email and password
- View profile account information and usage statistics
- Update name, contact number, and email
- Change password with current-password verification
- Log out and end the session

### Event discovery

- Browse upcoming events
- Search names, descriptions, and locations
- Filter by category, sticker, date range, and maximum price
- Sort by date or ticket price
- Navigate paginated event results
- Open event details
- View event schedule, location, organizer, categories, stickers, ticket types, inventory, rating, feedback, and event resources

### Ticket purchasing

- Select an active ticket type
- Select a quantity from one to ten
- Verify remaining inventory
- Create a unique ticket code
- Complete the purchase and create a payment record
- Automatically register the participant for the event
- Receive a success confirmation with the ticket code
- Reject purchases for past events

Payment data is recorded inside the application. The PHP flow is not a connection to an external payment gateway.

### My tickets and my events

- View all purchased or reserved tickets
- View ticket code, type, quantity, price, status, issue time, payment time, and check-in time
- Open event details from a ticket
- Print or download ticket pages
- Cancel eligible tickets before the event date
- Automatically reduce sold inventory on cancellation
- Record a negative refunded payment for paid ticket cancellations
- View upcoming, past, and attended event summaries

### Wishlist

- Add or remove events using AJAX
- View a dedicated wishlist page
- Remove individual events
- Clear the complete wishlist
- Display remaining ticket quantity and average rating

### Feedback

- Submit a one-to-five-star rating for past events
- Submit a written feedback message
- Update feedback previously submitted for the same event
- Review past events that are still missing feedback
- Submit feedback only for events in the participant's attendance registrations

### Notifications

- View notifications for registered events
- Show unread notification counts in the participant interface
- Mark individual notifications as read
- Mark all relevant notifications as read

## System Behavior

### Sessions

- The application uses PHP sessions
- Login sessions store `user_id`, `user_name`, `role`, and, for organizers, `user_email`
- Login regenerates the session ID
- Protected participant and organizer pages verify both the login ID and role
- Logout destroys or clears session state

### Transactions

Ticket purchases and cancellations use database transactions so ticket, inventory, participant registration, and payment changes are committed together or rolled back on failure.

### Ownership checks

Organizer pages verify that an event belongs to the logged-in organizer before editing, deleting, viewing, selling tickets, sending notifications, or exporting data.

### Data integrity

The database uses primary keys, unique constraints, foreign keys, cascading deletes, and indexed lookups. Events, ticket types, tickets, payments, feedback, wishlists, categories, stickers, and notifications are linked through relational tables.

### Responsive interface

Both dashboards include shared headers and sidebars, mobile sidebar toggling, responsive cards and tables, and role-specific navigation.

## Project Structure

```text
event-website week 02/
|-- index.php                 # Public landing page
|-- event.sql                 # Main database dump
|-- .htaccess                 # Apache configuration
|-- .gitignore
|-- config/
|   |-- db.php                # Shared MySQLi connection and session startup
|   |-- avatar.php            # Avatar upload helper
|   `-- event.sql             # Additional database dump copy
|-- organizers/
|   |-- dashboard.php
|   |-- registration.php
|   |-- login.php
|   |-- logout.php
|   |-- profile.php
|   |-- create_event.php
|   |-- edit_event.php
|   |-- delete_event.php
|   |-- my_events.php
|   |-- weekly.php
|   |-- tickets.php
|   |-- tickets_export.php
|   |-- tickets_stats.php
|   |-- stickers.php
|   |-- participants.php
|   |-- feedback.php
|   |-- print_feedback.php
|   |-- notify.php
|   |-- earnings.php
|   |-- earnings_export.php
|   |-- ticket_print.php
|   |-- download_ticket.php
|   `-- partials/
|       |-- header.php
|       |-- sidebar.php
|       `-- footer.php
`-- participants/
    |-- register.php
    |-- login.php
    |-- logout.php
    |-- dashboard.php
    |-- events.php
    |-- event_details.php
    |-- buy_ticket.php
    |-- my_events.php
    |-- my_tickets.php
    |-- print_ticket.php
    |-- feedback.php
    |-- wishlist.php
    |-- wishlist_toggle.php
    |-- wishlist_count.php
    |-- notifications.php
    |-- profile.php
    |-- partials/
    |   |-- header.php
    |   |-- sidebar.php
    |   `-- footer.php
    `-- assets/
        `-- js/
            `-- main (1).js
```

Some pages also create missing ticketing, payment, notification, or wishlist tables at runtime as a compatibility fallback.

## Technology Stack

| Area | Technology |
|---|---|
| Server | Apache through XAMPP |
| Application language | PHP 8+ |
| Database | MariaDB/MySQL |
| Database access | MySQLi |
| Interface | HTML5, CSS, JavaScript |
| Charts | Chart.js where referenced by the dashboards |
| Fonts | Google Fonts |
| QR images | `api.qrserver.com` external image service |
| Optional PDF generation | Dompdf |

The SQL dump was generated from MariaDB 10.11.16. The PHP code uses the `match` expression, so PHP 8.0 or newer is required.

## Requirements

- Windows with XAMPP or an equivalent Apache/PHP/MySQL environment
- PHP 8.0 or newer
- PHP MySQLi extension enabled
- MariaDB or MySQL
- Apache mod_rewrite enabled if relying on `.htaccess`
- A modern browser
- Internet access for Google Fonts, Chart.js assets, and external QR rendering

## Installation

1. Install XAMPP.
2. Place this project in a directory beneath `htdocs`, for example:

   ```text
   C:\xampp\htdocs\event-website week 02
   ```

3. Start Apache and MySQL from the XAMPP Control Panel.
4. Open phpMyAdmin:

   ```text
   http://localhost/phpmyadmin
   ```

5. Create a database named `event`.
6. Import `event.sql` from the project root.
7. Confirm that the database credentials in `config/db.php` match the local server.

## Configuration

The shared database configuration is in [config/db.php](config/db.php):

```php
$DB_HOST = 'localhost';
$DB_USER = 'root';
$DB_PASS = '';
$DB_NAME = 'event';
```

For a non-default XAMPP or production installation, update the host, username, password, or database name.

The database connection enables strict MySQLi error reporting and sets UTF-8 MB4 encoding.

## Database

The main schema is provided in [event.sql](event.sql).

### Core tables

| Table | Purpose |
|---|---|
| `admins` | Administrative accounts |
| `auditlogs` | Authentication and API activity audit records |
| `organizers` | Organizer accounts and profiles |
| `participants` | Participant accounts and profiles |
| `events` | Event name, description, date, time, and location |
| `eventorganizers` | Links organizers to events |
| `eventparticipants` | Links participants to events |
| `eventcategories` | Reusable event categories |
| `eventcategorymapping` | Links categories to events |
| `stickers` | Labels such as Hot, Featured, or New |
| `eventstickers` | Links stickers to events |
| `eventresources` | Event resource metadata and file paths |
| `tickettypes` | Ticket categories, prices, and inventory |
| `tickets` | Participant tickets and status lifecycle |
| `payments` | Purchases and refunds |
| `wishlist` | Participant saved events |
| `eventfeedback` | Participant ratings and comments |
| `notifications` | Event notifications |

### Important relationships

- One event can have multiple organizers, categories, stickers, ticket types, participants, feedback records, resources, notifications, and tickets.
- One participant can have multiple tickets, event registrations, wishlist entries, and feedback records.
- One ticket belongs to one participant, event, and ticket type.
- One payment belongs to one ticket.
- Foreign keys use cascading deletes for directly owned relational records where appropriate.

### Ticket statuses

- `reserved`: Ticket has been created but not paid
- `paid`: Ticket purchase is complete
- `used`: Participant was checked in
- `cancelled`: Ticket was cancelled

### Payment statuses

- `pending`
- `completed`
- `refunded`
- `failed`

Refund entries use a negative payment amount and `other` as the method.

## Running the Application

Open the project through Apache, for example:

```text
http://localhost/event-website%20week%2002/
```

The URL may differ if the project folder is renamed or hosted from a virtual host.

Entry points:

- Public landing page: `index.php`
- Organizer registration: `organizers/registration.php`
- Organizer login: `organizers/login.php`
- Organizer dashboard: `organizers/dashboard.php`
- Participant registration: `participants/register.php`
- Participant login: `participants/login.php`
- Participant dashboard: `participants/dashboard.php`

## Application Routes

### Organizer routes

| Page | Function |
|---|---|
| `registration.php` | Create an organizer account |
| `login.php` | Authenticate an organizer |
| `logout.php` | End the organizer session |
| `dashboard.php` | Summary, weekly events, revenue, and recent activity |
| `profile.php` | Update organizer profile and password |
| `create_event.php` | Create an event and inline categories |
| `edit_event.php` | Update event details |
| `delete_event.php` | Delete an owned event |
| `my_events.php` | Search and filter owned events |
| `weekly.php` | View the organizer's weekly event calendar |
| `tickets.php` | Configure ticket types and sell, cancel, or update tickets |
| `tickets_export.php` | Export event tickets as CSV |
| `tickets_stats.php` | Display ticket sales statistics |
| `stickers.php` | Create and attach stickers |
| `participants.php` | View, search, filter, check in, and export participants |
| `feedback.php` | View and filter feedback |
| `print_feedback.php` | Print feedback report |
| `notify.php` | Send and manage event notifications |
| `earnings.php` | View earnings reports and trends |
| `earnings_export.php` | Export payment records as CSV |
| `ticket_print.php` | Browser ticket print view |
| `download_ticket.php` | Optional Dompdf ticket download |

### Participant routes

| Page | Function |
|---|---|
| `register.php` | Create a participant account |
| `login.php` | Authenticate a participant |
| `logout.php` | End the participant session |
| `dashboard.php` | Summary, next event, featured events, and notifications |
| `events.php` | Browse, search, filter, sort, and paginate events |
| `event_details.php` | View event, ticket, category, sticker, resource, and feedback details |
| `buy_ticket.php` | Purchase or reserve tickets |
| `my_events.php` | View attended and upcoming registrations |
| `my_tickets.php` | View and cancel tickets |
| `print_ticket.php` | Browser print/view ticket |
| `feedback.php` | Submit or update rating and written feedback |
| `wishlist.php` | View, remove, or clear wishlist entries |
| `wishlist_toggle.php` | AJAX add/remove endpoint |
| `wishlist_count.php` | Return wishlist count |
| `notifications.php` | Read and manage notifications |
| `profile.php` | Update profile and password |

## Ticket and Payment Lifecycle

1. An organizer creates an event.
2. The organizer creates one or more ticket types with price and quantity.
3. A participant selects a ticket type and quantity.
4. The system verifies that the event is upcoming and enough inventory remains.
5. The system generates a unique `TKT-*` code.
6. The ticket is inserted with `paid` or selected purchase status.
7. The ticket type's sold quantity is incremented.
8. A completed payment record is inserted when the total is greater than zero.
9. The participant is added to `EventParticipants`.
10. The ticket can be printed and displayed with a QR payload.
11. The organizer can mark the ticket `used` for check-in.
12. Cancelling a paid ticket before the event marks it cancelled, restores sold inventory, and inserts a negative refund payment.

Maximum purchase quantity is ten tickets in one transaction.

## Exports and Printing

### CSV exports

- Earnings export includes payment ID, date, event, ticket type, unit price, quantity, participant, email, payment method, reference, and status.
- Ticket export includes ticket code, type, pricing, participant contact details, quantity, status, and lifecycle timestamps.
- Participant export includes participant and ticket information for an event.

CSV output includes a UTF-8 BOM for spreadsheet compatibility.

### Ticket printing

- `participants/print_ticket.php` provides a browser-renderable ticket with QR code and print layout.
- `organizers/ticket_print.php` provides an organizer-side ticket print view.
- `organizers/download_ticket.php` contains optional Dompdf PDF generation.

The organizer PDF route requires Composer dependencies and `vendor/autoload.php`. Dompdf is not included in the repository, and the route should be used only after installing Dompdf.

QR images are generated through an external service and require network access.

## Security and Access Control

- Login passwords are hashed with `password_hash()`
- Login passwords are checked with `password_verify()`
- Session IDs are regenerated after login
- Protected pages validate both `user_id` and role
- SQL queries use prepared statements for user-controlled values
- HTML output uses `htmlspecialchars()` where rendered
- Organizer ownership is checked before event and participant mutations
- Participants can only fetch or print their own tickets
- Profile updates use duplicate-email checks
- Avatar upload helper restricts uploads to JPG, PNG, WebP, and GIF and limits them to 2 MB

Additional production hardening is recommended:

- Move database credentials out of source code or environment-specific configuration
- Configure session cookie security flags
- Add CSRF protection to POST mutations
- Add server-side upload validation and remove only needed helper features
- Add rate limiting for login and registration
- Use HTTPS
- Add a real external payment gateway if real-money transactions are required
- Restrict directory listing and verify `.htaccess` support

## Known Integrations and Limitations

- The database includes `admins` and `auditlogs`, but no PHP administrator interface is implemented.
- Payment forms record payment data; they do not communicate with a live gateway.
- The external QR service requires internet access.
- Google Fonts and Chart.js CDN-style external resources require internet access unless replaced locally.
- Dompdf PDF generation requires Composer and is absent until `vendor/autoload.php` is installed.
- The `download_ticket.php` route references Dompdf and will fail until its dependency is installed.
- The project contains runtime table-creation fallbacks, which are useful for an existing development database but should not replace a controlled migration process in production.
- Some pages contain separate database connection setup, while others use [config/db.php](config/db.php).
- The public landing page and role pages use in-file CSS and JavaScript, with little shared styling outside PHP partials.
- The `.expo` directory is not part of the PHP application and should not be committed.

## Troubleshooting

### Database connection failed

- Confirm that Apache and MySQL are running
- Confirm database `event` exists
- Import [event.sql](event.sql)
- Verify credentials in [config/db.php](config/db.php)
- Confirm the PHP MySQLi extension is enabled

### `Class "Dompdf\Dompdf" not found`

Install Dompdf or use `participants/print_ticket.php`, which uses browser printing and does not require Composer.

### QR code does not appear

The QR is loaded from an external API. Verify internet access and browser network settings.

### Login redirects back or session information disappears

- Confirm PHP sessions are enabled
- Check browser cookies
- Make sure all pages are accessed on the same host and port
- Confirm the role stored in the session is `participant` or `organizer`

### Ticket or inventory updates fail

- Import the complete SQL dump
- Confirm foreign keys and InnoDB engine support
- Check that `Tickets`, `TicketTypes`, `Payments`, and `EventParticipants` exist
- Confirm the participant and organizer rows exist

### CSS or JavaScript assets do not load

- Use Apache rather than opening PHP files directly
- Verify the project URL and folder name
- Confirm shared partial paths are relative to each role directory
