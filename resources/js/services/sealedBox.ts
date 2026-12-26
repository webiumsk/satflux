import { x25519 } from "@noble/curves/ed25519.js";
import { fromB64, subtleCrypto, toB64 } from "./passphraseCrypto";

/**
 * Seals bytes to an X25519 public key: an ECIES seal, equivalent in shape to
 * libsodium's crypto_box_seal but built from the primitives already vendored
 * here (WebCrypto HKDF + AES-GCM, @noble curves). Only the holder of the secret
 * key opens it. `info` separates the purposes; a box never opens under another.
 */
export type SealedBox = {
    /** format version - bump on any wire change */
    v: 1;
    /** ephemeral X25519 public key (base64) */
    epkB64: string;
    /** AES-GCM IV (base64, 12 bytes) */
    ivB64: string;
    /** AES-GCM ciphertext incl. tag (base64) */
    ctB64: string;
};

/**
 * Bind the AES key to BOTH public keys so a captured blob cannot be replayed
 * against a different ephemeral/recipient pairing. salt = ephemeralPub||recipientXPub.
 */
async function deriveSealKey(sharedSecret: Uint8Array, ephemeralXPub: Uint8Array, recipientXPub: Uint8Array, info: string): Promise<CryptoKey> {
    const subtle = subtleCrypto();
    const ikm = await subtle.importKey("raw", sharedSecret as BufferSource, "HKDF", false, ["deriveKey"]);
    const salt = new Uint8Array(ephemeralXPub.length + recipientXPub.length);
    salt.set(ephemeralXPub, 0);
    salt.set(recipientXPub, ephemeralXPub.length);
    return subtle.deriveKey(
        { name: "HKDF", hash: "SHA-256", salt, info: new TextEncoder().encode(info) },
        ikm,
        { name: "AES-GCM", length: 256 },
        false,
        ["encrypt", "decrypt"],
    );
}

export async function sealTo(recipientXPub: Uint8Array, plain: Uint8Array, info: string): Promise<SealedBox> {
    const ephemeralSec = x25519.utils.randomSecretKey();
    const ephemeralPub = x25519.getPublicKey(ephemeralSec);
    const shared = x25519.getSharedSecret(ephemeralSec, recipientXPub);
    const key = await deriveSealKey(shared, ephemeralPub, recipientXPub, info);
    const iv = crypto.getRandomValues(new Uint8Array(12));
    const ct = await subtleCrypto().encrypt(
        { name: "AES-GCM", iv, additionalData: recipientXPub as BufferSource },
        key,
        plain as BufferSource,
    );
    ephemeralSec.fill(0);
    shared.fill(0);
    return { v: 1, epkB64: toB64(ephemeralPub), ivB64: toB64(iv), ctB64: toB64(new Uint8Array(ct)) };
}

/** null on any failure. */
export async function openSealed(recipientXSec: Uint8Array, sealed: SealedBox, info: string): Promise<Uint8Array | null> {
    if (!sealed || sealed.v !== 1) return null;
    try {
        const recipientXPub = x25519.getPublicKey(recipientXSec);
        const ephemeralPub = fromB64(sealed.epkB64);
        const shared = x25519.getSharedSecret(recipientXSec, ephemeralPub);
        const key = await deriveSealKey(shared, ephemeralPub, recipientXPub, info);
        shared.fill(0);
        return new Uint8Array(await subtleCrypto().decrypt(
            { name: "AES-GCM", iv: fromB64(sealed.ivB64) as BufferSource, additionalData: recipientXPub as BufferSource },
            key,
            fromB64(sealed.ctB64) as BufferSource,
        ));
    } catch {
        return null;
    }
}
