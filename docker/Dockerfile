# =====================================================================
# 인트라넷 앱 이미지 (nginx + PHP-FPM + 소스)
#
# 빌드  : docker compose build            (PHP 8.3 기본)
#         PHP_VERSION=7.4 docker compose build   (7.4 로 빌드)
# ※ PHP 7.4 는 2022-11 보안 지원 종료 → 새 서버는 8.x 권장. 코드는 7.4 / 8.x 모두 동작
# =====================================================================
ARG PHP_VERSION=8.3

# ---------- 1) 라이브러리 설치 단계 (HTMLPurifier) ----------
# 최종 이미지에는 composer 가 들어가지 않음 → 결과물(vendor)만 복사
FROM composer:2 AS vendor
WORKDIR /app
COPY composer.json ./
COPY app ./app
COPY db ./db
RUN composer install --no-dev --no-interaction --no-progress --prefer-dist --optimize-autoloader

# ---------- 2) 실행 이미지 ----------
FROM php:${PHP_VERSION}-fpm

# nginx 설치 + PHP 확장 (mysqli : DB / opcache : 속도)
# mbstring · openssl · json 은 공식 PHP 이미지에 기본 포함
RUN apt-get update \
 && apt-get install -y --no-install-recommends nginx \
 && rm -rf /var/lib/apt/lists/* \
 && docker-php-ext-install mysqli opcache \
 && rm -f /etc/nginx/sites-enabled/default

# 설정 파일
COPY docker/php.ini       /usr/local/etc/php/conf.d/zz-intranet.ini
COPY docker/fpm-pool.conf /usr/local/etc/php-fpm.d/zz-intranet.conf
COPY docker/nginx.conf    /etc/nginx/conf.d/intranet.conf
COPY docker/entrypoint.sh /usr/local/bin/intranet-entrypoint
RUN chmod +x /usr/local/bin/intranet-entrypoint

# 소스 (.dockerignore 로 개발용 설정·업로드·DB 데이터 제외)
WORKDIR /var/www/intranet
COPY . .
COPY --from=vendor /app/vendor ./vendor

# 실행 중 PHP 가 써야 하는 폴더만 www-data 소유 (나머지 소스는 읽기 전용)
RUN mkdir -p config files public/upload \
 && chown -R www-data:www-data config files public/upload

EXPOSE 80

ENTRYPOINT ["intranet-entrypoint"]
