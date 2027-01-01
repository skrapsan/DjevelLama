# Login with Google and Discord

Both are off until an administrator adds their keys. You can use one, both or none. Neither costs anything, and people can go on using a password.

You need the site on its final address, with HTTPS. Open **Administration** in DjevelLama and find **Login with Google and Discord**. Each service has a **redirect address** there, which you copy in the steps below. It must be the same in both places, letter for letter.

The services' own pages: [Google](https://support.google.com/cloud/answer/15549257) and [Discord](https://docs.discord.com/developers/topics/oauth2).

Google and Discord change these pages now and then, so names may differ a little from what you see.

## Google

1. Open the [Google Cloud console](https://console.cloud.google.com/) and create a project, for example "DjevelLama". You do not need to turn on billing.
2. Find **Google Auth Platform** in the menu or with the search field, and choose **Get started**.
3. Write a name for the app, which people see when they log in, and your support email address. Choose **External** as the audience, so people outside your own organisation can use it. Add a contact address and finish.
4. Open **Clients**, choose **Create client**, and choose **Web application**.
5. Under **Authorised redirect URIs**, add the redirect address for Google from DjevelLama. Leave **Authorised JavaScript origins** empty.
6. Create it, and copy the **client ID** and the **client secret** to DjevelLama. Google may show the secret only this once. Press **Turn on**.
7. Open **Audience** and choose **Publish app**, so everyone can use it, not just test users. DjevelLama asks only for name, email address and profile, which Google does not count as sensitive. Google may still show your site's address instead of the app's name until it has checked the name. If you upload a logo, Google wants to check that too, so it is simplest to leave it out.

## Discord

1. Open the [Discord developer portal](https://discord.com/developers/applications) and choose **New Application**. The name is what people see when they log in.
2. Open **OAuth2** in the menu.
3. Under **Redirects**, add the redirect address for Discord from DjevelLama, and save.
4. Copy the **client ID**. Choose **Reset Secret** to see the **client secret**, and copy that too. Paste both into DjevelLama and press **Turn on**.

You do not need a bot, and no server has to be connected.

## Try it

Open your own account page and press **Connect Google** or **Connect Discord**. Then log out and log in with the new button.

- **"redirect_uri_mismatch" or "Invalid OAuth2 redirect_uri":** the redirect address at the service is not the same as in DjevelLama. Look for `http` instead of `https`, `www`, or a slash at the end.
- **"… did not confirm who you are":** most often the client secret is wrong. Create a new one and save it in DjevelLama. The reason is in `data/logs/error.log`.
- **You moved the site to another address:** save the keys again in DjevelLama, and add the new redirect address at the service.

## Who gets in

- Someone who has an account logs in with the password once and connects Google or Discord on the account page. DjevelLama never does this by itself, not even when the email address is the same.
- Someone new needs an invite link. If sign-up is open, they can also ask for an account, and an administrator decides.
- DjevelLama saves the id, name or email address of the Google or Discord account, and nothing else. It gets no access to email, contacts, messages or servers.
