# veilonow.io website

The Veilo VPN shop: signup, plans, NOWPayments crypto checkout and automatic
account creation on the Veilo panel. Plain PHP 8 + SQLite, deployed to Hostinger
from this `website` branch.

- Prices and plans: `app/plans.php`
- First-time setup: open `/setup.php` with the setup key; later edit settings from `/admin.php`
- Secrets and the database live outside the web root in `../veilo-data/`
- `/install` serves the Veilo panel installer script
