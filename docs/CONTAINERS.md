# NyayaRAG 0.4 · Linux amd64

This is a private image for a Docker host. Keep it private until distribution rights for the embedded corpus are clear. Install Docker Engine and Compose v2. Extract the ZIP into a new, private directory. The app image is included. Compose also pulls MySQL and Redis on first run.

```sh
sha256sum -c SHA256SUMS
docker load -i nyayarag-0.4.tar.gz
python3 docker/prepare.py
docker compose up -d --no-build --wait
python3 docker/smoke.py
docker compose exec app php84 bin/check.php
```

For a source build, generate var/corpus.sqlite and var/retrieval.sqlite with bin/corpus.py and bin/accelerate.py first, run the prepare command and use `docker compose up -d --build --wait`. The app serves only on 127.0.0.1:8080. Terminate HTTPS at a reverse proxy and restrict incoming requests there. Enforce rates per real client IP at the edge. Set NYAYA_PORT for an alternate loopback port. Cookies require HTTPS for login. Use a single replica with the persistent state volume. SQLite is local to this deployment.

The private secrets directory has owner-only access. Back it up separately from MySQL. Compose mounts individual files. Only configured services can read them. Use a password manager to replace the contents of the empty provider files. Files start read-only, so enable owner write for the one you need and restore mode 0444 afterward. Never change the directory to world-readable. Never pass raw keys on the command line. Recreate the app after changes. Retrieve your enrollment code from secrets/invite privately. Keep secrets/app_key for the lifetime of your encrypted data.

For the full Pinecone index, populate pinecone_host and pinecone_key with a query-only credential, and groq_key for selection. Set NYAYA_VECTORS=ri1, NYAYA_GROQ_MODEL=qwen/qwen3.8-27b and NYAYA_PROVIDERS=groq in the shell before `docker compose up -d --no-build --force-recreate app`. If Groq returns HTTP 429 the app can make one request to openai/gpt-oss-120b with the same account. Set NYAYA_GROQ_FALLBACK_MODEL to an empty string to disable. For approved fallback providers fill openrouter_key and gemini_key, then use NYAYA_PROVIDERS=groq,openrouter,google. Research works locally without providers. AI use is opt-in for signed-in accounts. Empty or unsupported answers can be withheld. Do not use confidential matters for testing.

The public prompt cache has a 180-second TTL. Keys are keyed digests. Values are authenticated ciphertext. Workspace chat bypasses Redis. Remove the cache by setting CACHE_SECONDS to zero in the app configuration. Provider-side cache behavior is separate. No access to the Docker socket is needed. MySQL and Redis have no published ports. Check backups and updates, test a restore and monitor quotas. Use `docker compose down` without the volumes flag to stop. Preserve database, state volume and secret backups together.

To tag and upload to your own private registry after access and dataset rights are confirmed, set REGISTRY_PATH to the private destination and use `docker tag nyayarag:0.4 "$REGISTRY_PATH:0.4"` followed by `docker push "$REGISTRY_PATH:0.4"`. Never put credentials inside the image.
