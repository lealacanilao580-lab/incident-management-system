
FROM php:8.2-apache

# Install PHP database extensions
RUN docker-php-ext-install mysqli pdo_mysql

# Enable Apache URL rewriting
RUN a2enmod rewrite

# Allow the 10 MB photo/video uploads the report form advertises
RUN { echo "upload_max_filesize=12M"; echo "post_max_size=16M"; echo "memory_limit=256M"; } > /usr/local/etc/php/conf.d/uploads.ini

# Set website directory
WORKDIR /var/www/html

# Copy website files
COPY . /var/www/html/

# Set permissions
RUN chown -R www-data:www-data /var/www/html

# Expose Apache port
EXPOSE 80

# Start Apache
CMD ["apache2-foreground"]
