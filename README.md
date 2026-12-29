# Keycloak PSR-15 middleware

PSR-15 middleware for Keycloak, built on [keycloak-bridge-core](https://github.com/apacheborys/keycloak-bridge-core).
It accepts Keycloak access tokens on API requests and answers refusals with the same JSON body and status codes as
the Symfony bundle and the Laravel bridge. It also has a PSR-15 handler for the signed Keycloak events webhook. It
works in any PSR-15 stack (Yii3, Mezzio, Slim), and the Yii3 bridge builds on it.

## Status

Being set up (milestone M7). The design is
[ADR 0016](https://github.com/apacheborys/keycloak-cluster/blob/main/docs/architecture/adr/0016-shared-bridge-core-for-framework-adapters.md)
in the demo stand, [keycloak-cluster](https://github.com/apacheborys/keycloak-cluster). There is no release yet,
and the package is not on Packagist.

## License

MIT, see [LICENSE](LICENSE).
