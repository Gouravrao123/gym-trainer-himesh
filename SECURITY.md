# Security
In place: hashed passwords, prepared statements, output escaping, CSRF tokens, deny-by-default routes with role checks, client queries scoped to the session user, login throttling, session regeneration and timeouts, CSP and HSTS, audit log for client changes.

Limits: not penetration tested; no MFA, password reset or email verification; throttling can be sidestepped from many IPs; registration can still hint that an email exists; CDN scripts and fonts are third-party and have no integrity hash; no upload handling yet; single trainer only.
