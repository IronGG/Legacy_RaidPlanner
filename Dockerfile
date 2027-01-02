FROM php:8.3-apache

# Le site sert uniquement public/ ; src/, data/ et seed/ restent hors de la racine web.
ENV APACHE_DOCUMENT_ROOT=/var/www/app/public
RUN sed -ri -e 's!/var/www/html!${APACHE_DOCUMENT_ROOT}!g' /etc/apache2/sites-available/*.conf /etc/apache2/apache2.conf \
 && a2enmod headers \
 && printf "ServerTokens Prod\nServerSignature Off\n" > /etc/apache2/conf-enabled/zz-hardening.conf \
 && printf "expose_php = Off\ndisplay_errors = Off\nlog_errors = On\nsession.use_only_cookies = 1\nsession.use_trans_sid = 0\n" > /usr/local/etc/php/conf.d/zz-hardening.ini \
 && printf "upload_max_filesize = 26M\npost_max_size = 28M\n" > /usr/local/etc/php/conf.d/zz-uploads.ini

# Les fichiers privés restent hors du DocumentRoot ; les icônes importées ne sont jamais exécutables.
RUN printf '%s\n' '<Directory /var/www/app/public>' '    Options -Indexes' '    AllowOverride None' '</Directory>' '<Directory /var/www/app/public/assets/classes/custom>' '    <FilesMatch "(?i)^(?![a-z0-9_-]+[.](png|jpe?g|webp|gif)$).*">' '        Require all denied' '    </FilesMatch>' '</Directory>' '<FilesMatch "^[.]">' '    Require all denied' '</FilesMatch>' > /etc/apache2/conf-enabled/zz-app-isolation.conf

# Ne pas journaliser les paramètres URL (notamment la clé du cron historique).
RUN sed -i 's/CustomLog .* combined/CustomLog ${APACHE_LOG_DIR}\/access.log legacy_safe/' /etc/apache2/sites-available/000-default.conf \
 && printf '%s\n' 'LogFormat "%h %l %u %t \"%m %U %H\" %>s %b" legacy_safe' > /etc/apache2/conf-enabled/zz-safe-log.conf

RUN apt-get update && apt-get install -y --no-install-recommends libpng-dev libjpeg62-turbo-dev libwebp-dev libfreetype6-dev fonts-dejavu-core libzip-dev \
 && docker-php-ext-configure gd --with-jpeg --with-webp --with-freetype \
 && docker-php-ext-install gd zip \
 && rm -rf /var/lib/apt/lists/*

COPY --chown=www-data:www-data . /var/www/app
RUN mkdir -p /var/www/app/data && chown www-data:www-data /var/www/app/data
VOLUME /var/www/app/data

RUN printf '%s\n' '<Directory /var/www/app/public/assets/portal>' '    Require all denied' '</Directory>' '<Directory /var/www/app/public/assets/journal>' '    Require all denied' '</Directory>' > /etc/apache2/conf-enabled/zz-portal-media.conf
