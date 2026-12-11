# PesoLens Laravel application

Read the [project setup guide](../../README.md) and [architecture contract](../../ARCHITECTURE.md) for installation, source coverage, refresh commands, scheduling and API documentation.

From this directory, run composer install, composer setup, then php artisan serve. The setup imports the bundled public SQLite snapshots without scraping or an AI key.

Keep provider keys in .env. Never publish .env, database files, private storage or logs. Python collectors live in ../../services/ingestion; SAHOD_PYTHON can select the interpreter.
