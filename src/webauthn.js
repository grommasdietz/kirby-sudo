// Passkey assertions in the payload format that Kirby's WebAuthn service
// verifies. Kirby keeps its own Panel helper internal, so this mirrors its
// base64url encoding.

function toBuffer(value) {
  if (typeof value !== "string") return value;

  let text = value;
  if (text.startsWith("=?BINARY?B?") && text.endsWith("?=")) {
    text = text.slice(11, -2);
  }

  const base64 =
    text.replace(/-/g, "+").replace(/_/g, "/") +
    "=".repeat((4 - (text.length % 4)) % 4);

  return Uint8Array.from(atob(base64), (character) => character.charCodeAt(0))
    .buffer;
}

function toBase64Url(buffer) {
  if (buffer === null || buffer === undefined) return null;

  let binary = "";
  for (const byte of new Uint8Array(buffer)) {
    binary += String.fromCharCode(byte);
  }

  return btoa(binary)
    .replace(/\+/g, "-")
    .replace(/\//g, "_")
    .replace(/=+$/, "");
}

function requestOptions(publicKey) {
  const options = { ...publicKey };

  if (typeof options.challenge === "string") {
    options.challenge = toBuffer(options.challenge);
  }

  if (Array.isArray(options.allowCredentials)) {
    options.allowCredentials = options.allowCredentials
      .filter((credential) => typeof credential?.id === "string")
      .map((credential) => ({ ...credential, id: toBuffer(credential.id) }));
  }

  return { publicKey: options };
}

export function passkeysSupported() {
  return (
    typeof window !== "undefined" &&
    typeof window.PublicKeyCredential === "function" &&
    typeof navigator?.credentials?.get === "function"
  );
}

/** The user dismissed the browser prompt, or the browser refused to show it. */
export function passkeyCancelled(error) {
  return error?.name === "NotAllowedError" || error?.name === "AbortError";
}

/**
 * Asks the browser for a passkey assertion and returns
 * the JSON payload for `sudo/unlock`.
 */
export async function requestPasskeyAssertion(publicKey) {
  const credential = await navigator.credentials.get(requestOptions(publicKey));
  const { id, rawId, response } = credential;

  return JSON.stringify({
    id,
    rawId: toBase64Url(rawId),
    client: toBase64Url(response.clientDataJSON),
    authenticator: toBase64Url(response.authenticatorData),
    signature: toBase64Url(response.signature),
    user: response.userHandle ? toBase64Url(response.userHandle) : null,
  });
}
