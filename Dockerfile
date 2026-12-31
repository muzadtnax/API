FROM php:8.2-cli

# Install ekstensi PHP dan dependensi sistem yang dibutuhkan Laravel
RUN apt-get update && apt-get install -y \
    git unzip libzip-dev libpng-dev libonig-dev libxml2-dev \
    && docker-php-ext-install pdo_mysql mbstring zip exif pcntl bcmath gd

# Install Composer
COPY --from=composer:latest /usr/bin/composer /usr/bin/composer

# Set folder kerja
WORKDIR /var/www/html
COPY . .

# Install dependensi Laravel
RUN composer install --no-dev --optimize-autoloader

# Atur izin folder storage & cache
RUN chmod -R 777 storage bootstrap/cache

# Jalankan server Laravel pada port yang disediakan Render
CMD php artisan migrate --force && php artisan serve --host=0.0.0.0 --port=${PORT:-8000}
