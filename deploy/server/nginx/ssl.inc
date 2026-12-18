ssl_certificate     /etc/letsencrypt/live/amana/fullchain.pem;
ssl_certificate_key /etc/letsencrypt/live/amana/privkey.pem;
ssl_protocols       TLSv1.2 TLSv1.3;
ssl_session_cache   shared:amana:10m;
ssl_session_timeout 1d;
