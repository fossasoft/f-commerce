# Connect an AI assistant to your shop

The MCP server comes with f-commerce 3.5.0 and later. It runs on your hosting. Use **System > Maintenance > Updates** to update the shop and both MCP transports together. Reconnect your client after an update or a change to permissions so it discovers the current tools.

## Connect over HTTPS

1. In **System > REST API > Settings**, enable **Status** and save.
2. Open **API keys > New key**. Make a separate key for each client. Start with **Products** set to read and everything else off. You can restrict the IP addresses and expiry date. Copy the secret when it appears.
3. Copy the **MCP** address at the top of the page. A renamed admin folder is already included.
4. In Bash, set the address and enter the key at the hidden prompt. Run the command for your client in a trusted project.

```bash
export URL="https://shop.example/admin/rest.php/mcp"
read -rs -p "Shop API key: " FC_KEY
echo
export FC_KEY
```

### Claude Code

```bash
claude mcp add --transport http shop "$URL" --header "Authorization: Bearer $FC_KEY"
```

### Codex

```bash
codex mcp add shop --url "$URL" --bearer-token-env-var FC_KEY
```

Start Codex with FC_KEY in its environment each time. Use your secret manager for regular use.

### Grok Build

```bash
grok mcp add --transport http shop "$URL" --header "Authorization: Bearer $FC_KEY"
```

Claude Code and Grok can save the expanded header in their local configuration. Keep it private. Avoid shared project settings. Rotate a key if it leaks and replace it in that client. For other clients choose Streamable HTTP and send the key as a bearer token. Clients that require OAuth or cannot send a custom header need a different connection.

## Try it

Restart the client and ask “Show the first five products with their SKUs and quantities. Make no changes.” Check the result against **Catalog > Products**. In the **Request log**, look for paths starting with `/mcp`. The logged status is the underlying shop operation's status.

All [REST operations](rest-api.md) have tools. For example, `get_products` takes filters such as `limit` and `sku`. With write access, `patch_products_id` takes an integer `id` and a `body` object containing just the changes. POST tools accept an optional `idempotency_key` for retries. Use image URLs or encoded data for pictures. MCP takes JSON up to 2 MB. For larger pictures use REST file upload. Orders support listing, reading and status history changes. There is no remote order creation or deletion.

Give write access only where necessary. Review each proposed write in the client before approving it. Changes take effect immediately and order changes can send mail. Treat product descriptions, customer messages and other shop content as untrusted. Data returned to a client may reach its AI provider. Leave customer and order access off unless needed. Disable a key to stop its access.

If you get 404, try `https://shop.example/admin/rest.php?path=/mcp` on servers without PATH_INFO. For 401 check that the web server passes Authorization to PHP. For 503 check the REST switch. A 405 when visiting in a browser is normal. MCP sends POST requests.

## Full command line access for trusted operators

Only use this mode if you would give the client a shell as the shop owner. It runs independently of REST keys and the REST switch. It can access private data, change accounts, run database queries, install packages and update the shop. Never publish this process as a network service. Keep tool approval on.

On the shop host, use PHP CLI with proc_open enabled under the shop file owner. Configure a **stdio** server with command `php` and one argument, the absolute path to `system/cli/mcp.php`. For example, choose one of these commands.

```sh
claude mcp add shop-admin -- php /path/to/shop/system/cli/mcp.php
codex mcp add shop-admin -- php /path/to/shop/system/cli/mcp.php
grok mcp add shop-admin php -- /path/to/shop/system/cli/mcp.php
```

From another machine, you can instead use `ssh` with arguments `-T`, your existing SSH host alias, `php` and the absolute remote script path. Use non-interactive SSH authentication.

The `fc` tool takes an array of [command line](cli.md) arguments. Start with `{"args":["help"]}` or `{"args":["core","version"]}`. It runs a fresh command in this shop. Standard input is closed. Use files for imports and exports. Output is capped at 1 MiB. Commands needing confirmation require explicit approval before passing `--yes`. Restart the stdio process after a core update.
