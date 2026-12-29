# Nextcloud's app store

In the store, Nextcloud itself installs Mihrab from **Apps**, tells of new versions and updates it with one press. Each release is signed and sent to the store by `release.yml`, with the two secrets below.

This was done once, in December 2026 (the certificate is good until April 2037); it is here for a key that is lost or a certificate that has to be renewed. A certificate with another key takes away every release that is in the store.

1. **A key**, on your own machine. Keep `mihrab.key` somewhere safe: whoever has it can sign as Mihrab.

   ```sh
   mkdir -p ~/.nextcloud/certificates && cd ~/.nextcloud/certificates
   openssl req -nodes -newkey rsa:4096 -keyout mihrab.key -out mihrab.csr -subj "/CN=mihrab"
   ```
2. **A certificate.** Sign in at [apps.nextcloud.com](https://apps.nextcloud.com) and [submit the app](https://apps.nextcloud.com/developer/apps/submit), with what is in `mihrab.csr` and a link to this repository. Press the last button yourself: the store signs the request off in your name, with your account's email address, which anyone can then see on GitHub, and Nextcloud lets only a person do that. The store opens a request on [app-certificate-requests](https://github.com/nextcloud/app-certificate-requests) for you to follow. Nextcloud answers there with `mihrab.crt`; save it beside the key.
3. **The name.** [Register the app](https://apps.nextcloud.com/developer/apps/new), with the certificate and this signature:

   ```sh
   echo -n "mihrab" | openssl dgst -sha512 -sign mihrab.key | openssl base64
   ```
4. **The secrets.** The [API token](https://apps.nextcloud.com/account/token) and the key:

   ```sh
   gh secret set APPSTORE_TOKEN -R MihrabHQ/mihrab-nextcloud
   gh secret set APP_PRIVATE_KEY -R MihrabHQ/mihrab-nextcloud < mihrab.key
   ```

A signed version is known by its `appinfo/signature.json`, and the app then leaves updating to Nextcloud; those who installed it from GitHub are offered the store's next version there too. A release that has been signed once must be signed from then on.
