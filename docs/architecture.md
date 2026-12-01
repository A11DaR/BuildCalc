# BuildCalc Studio — account version architecture

## Technology

Vanilla JavaScript, HTML5, CSS3 and SVG for the interface and calculations; Fetch API for communication; PHP 8.1+ with PDO and PHP sessions for authentication and persistence; MariaDB/MySQL for relational data. XAMPP is the local development environment (Apache, PHP, MariaDB and phpMyAdmin), not a framework. No third-party frontend or backend framework is required.

## ERD

```mermaid
erDiagram
 USER_ACCOUNT ||--o{ PROJECT : owns
 PROJECT ||--|{ ESTIMATE_ITEM : contains
 USER_ACCOUNT {
  int user_id PK
  varchar username UK
  varchar password_hash
  timestamp created_at
 }
 PROJECT {
  int project_id PK
  int user_id FK
  varchar client_id
  varchar project_name
  decimal budget_kzt
  timestamp updated_at
 }
 ESTIMATE_ITEM {
  int item_id PK
  int project_id FK
  varchar client_id
  smallint position_no
  enum material_type
  varchar label
  json inputs_json
  enum pack_mode
  json pack_prices_json
 }
```

The unique owner/client and project/client keys scope identifiers to their owner. A saved project has at least one estimate item, enforced by the API; the SQL foreign key prevents orphan items. Prices, dimensions and package options are stored as inputs; calculation results are reconstructed by calc.js.

## Level 1 DFD

```mermaid
flowchart TD
 U[User]
 A((1.0 Authenticate))
 B((2.0 Calculate material))
 C((3.0 Manage estimate))
 D((4.0 Save or retrieve projects))
 E((5.0 Export estimate))
 S1[(D1 USER_ACCOUNT)]
 S2[(D2 PROJECT)]
 S3[(D3 ESTIMATE_ITEM)]
 U -->|Username and password| A
 A -->|Account record and hash| S1
 S1 -->|User ID and stored hash| A
 A -->|Authentication result| U
 U -->|Measurements and prices| B
 B -->|Quantity and cost| U
 B -->|Calculated item| C
 U -->|Edits and budget| C
 C -->|Estimate summary| U
 A -->|Authenticated user ID via session| D
 C -->|Project and item inputs| D
 U -->|Save or open or delete request| D
 D -->|Owner-scoped project record| S2
 S2 -->|Owned project records| D
 D -->|Item records linked by project ID| S3
 S3 -->|Stored item inputs| D
 D -->|Saved project and inputs| C
 D -->|Status and project list| U
 C -->|Current estimate| E
 E -->|CSV or JSON or print output| U
```

Guest projects remain in browser localStorage; the diagram describes the authenticated server path.

## Traceability

| DFD data store | ERD entity | SQL table | Key relationship |
| --- | --- | --- | --- |
| D1 | USER_ACCOUNT | user_account | user_id PK |
| D2 | PROJECT | project | user_id FK → user_account.user_id |
| D3 | ESTIMATE_ITEM | estimate_item | project_id FK → project.project_id |

Registration writes a password hash to D1; login verifies the hash and establishes a session. Project operations derive the owner ID from the session, not a client-supplied user ID. Project and item changes are saved in one transaction. See [schema.sql](../dist/schema.sql) for data types and constraints.

## Deployment status

Source code is published on GitHub. Registration and server storage require PHP and MariaDB; GitHub Pages alone cannot execute this backend. Follow the [README](../README.md) to start the XAMPP version. End-to-end server and browser testing is still required.
