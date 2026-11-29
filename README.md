## About this Project



## ✅ Project Setup Instructions

1. Clone the repository

For Local Machine:

```sh
git clone https://github.com/Mirza-Md-Golam-Nabi/school.git
```

For Live Server or cPanel:

```sh
git clone https://github.com/Mirza-Md-Golam-Nabi/school.git .
```

2. Goto project folder

```sh
cd school
```

3. Install dependencies using Composer

```sh
composer install
```

If you want to install it in cPanel, first check **composer** is install or not. For checking:

```sh
composer -v
```

If you see "**Composer Not Found**", you need to install Composer on your system.
Follow this guide [Composer install in cPanel](https://github.com/Mirza-Md-Golam-Nabi/tips/blob/master/laravel/composer/README.md#composer-install-in-cpanel-%EF%B8%8F)

4. Create the **.env** file

Copy the example environment file:

```sh
cp .env.example .env
```

5. Run this command:

```sh
alias php="/opt/cpanel/ea-php83/root/usr/bin/php"
```

```sh
php artisan key:generate
```

```sh
php artisan webpush:vapid
```

6. Create the database

Create a database named:

```sh
school
```

7. Run migrations and seeders

Run the following command to migrate and seed the database:

```sh
php artisan migrate --seed
```

8. Run the application

```sh
npm install
```

and

```sh
npm run build
```

and

```sh
php artisan serve
```

## 🚀 Deploy on cPanel with `deploy.sh`

On a live server you can use `deploy.sh` instead of the manual steps above. Run it from the project folder:

```sh
bash deploy.sh
```

**First deploy** (no `.env` file yet). The script asks for:

- `APP_URL` (press Enter to accept the suggested value)
- `DB_DATABASE`
- `DB_PASSWORD`

It then creates `.env`, generates the app key and the push notification (VAPID) keys, creates `.htaccess`, and links `public/storage`.

**Every deploy** (first and later). The script:

1. Pulls the latest code from the `dev` branch
2. Runs `composer install` (it downloads `composer.phar` if it isn't there)
3. Turns on maintenance mode
4. Runs migrations
5. Adds any new permissions (`PermissionSeeder`)
6. Clears and rebuilds the cache
7. Restarts the queue worker
8. Turns off maintenance mode

> ⚠️ The push notification keys are generated only on the first deploy. Do not run `php artisan webpush:vapid` again on a live server: new keys stop notifications for every user who has already turned them on, and they have to turn them on again.

`deploy.sh` does not do the following, so do them yourself:

- **Seed the database.** On a new server, run `php artisan db:seed --force` once after the first deploy.
- **Build frontend assets.** `public/build` is not in Git. Run `npm run build` locally and upload the `public/build` folder to the server.

## 🔑 Default Login Credentials

When the seeder file is executed, default users are created in the `users` table for all three panels - **Admin**, **Teacher**, and **Student**.

| Panel   | Email                                             | Password   |
| ------- | -------------------------------------------------- | ---------- |
| Admin   | `admin@example.com`   | `password` |
| Teacher | `teacher@example.com` | `password` |
| Student | `student@example.com` | `password` |

> ⚠️ These are default seeder credentials meant for local/testing environments only. Make sure to change them before deploying to production.

