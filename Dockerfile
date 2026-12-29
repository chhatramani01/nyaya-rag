FROM alpine:3.23
RUN apk add --no-cache apache2 ca-certificates php84 php84-apache2 php84-ctype php84-curl php84-mbstring php84-opcache php84-pdo_mysql php84-pdo_sqlite php84-session php84-sodium \
 && addgroup -g 12001 nyaya && adduser -DH -u 12001 -G nyaya nyaya \
 && mkdir -p /srv/app/var /srv/maps && chown nyaya:nyaya /srv/app/var && chmod 700 /srv/app/var \
 && ln -s /srv/maps/corpus.sqlite /srv/app/var/corpus.sqlite && ln -s /srv/maps/retrieval.sqlite /srv/app/var/retrieval.sqlite
COPY docker/httpd.conf /etc/apache2/httpd.conf
COPY docker/php.ini /etc/php84/conf.d/99-nyaya.ini
COPY docker/health.php /srv/health.php
WORKDIR /srv/app
COPY src/ src/
COPY public/ public/
COPY bin/ bin/
COPY eval/ eval/
COPY var/*.sqlite /srv/maps/
RUN chmod 444 /srv/maps/*.sqlite && httpd -t && php84 -r 'require "src/init.php";exit(count(lexical(corpus(),"constitution","31",[]))>0?0:1);'
USER 12001:12001
EXPOSE 8080
HEALTHCHECK --interval=30s --timeout=8s --start-period=30s --retries=3 CMD ["php84","/srv/health.php"]
CMD ["httpd","-D","FOREGROUND"]
