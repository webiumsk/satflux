import { sha256 } from "@noble/hashes/sha2.js";
import { ed25519 } from "@noble/curves/ed25519.js";
import { openSealed, sealTo, type SealedBox } from "./sealedBox";

/**
 * Sealed box for a company invite (docs/COMPANY_SHARING.md, "C4").
 *
 * A shared company's SharedOwner secret must reach the invitee without ever
 * touching the server in the clear. The invitee is an existing user whose
 * long-term public key is an Ed25519 SIGNING key (users.guest_recovery_public_key,
 * derived in services/accountSeed.ts). We convert that key to X25519, do an
 * ephemeral-static ECDH, and wrap the secret with AES-GCM (services/sealedBox.ts).
 *
 * The server stores the opaque `SealedInvite` and never sees the plaintext.
 * Only the holder of the invitee's Ed25519 seed can open it.
 */

const HKDF_INFO = "satflux-company-invite-v1";

export type SealedInvite = SealedBox;

/** 32-byte hex Ed25519 public key (the guest_recovery_public_key format). */
function edPubFromHex(hex: string): Uint8Array | null {
    const clean = hex.trim().toLowerCase();
    if (!/^[a-f0-9]{64}$/.test(clean)) return null;
    const bytes = new Uint8Array(32);
    for (let i = 0; i < 32; i++) bytes[i] = Number.parseInt(clean.slice(i * 2, i * 2 + 2), 16);
    return bytes;
}

/** Seal a UTF-8 secret to the invitee's Ed25519 public key (64 hex chars). */
export async function sealCompanyInviteSecret(recipientEd25519PubHex: string, secret: string): Promise<SealedInvite | null> {
    const edPub = edPubFromHex(recipientEd25519PubHex);
    if (!edPub) return null;
    let recipientXPub: Uint8Array;
    try {
        recipientXPub = ed25519.utils.toMontgomery(edPub);
    } catch {
        return null;
    }
    return sealTo(recipientXPub, new TextEncoder().encode(secret), HKDF_INFO);
}

/** Open a sealed invite with the invitee's Ed25519 seed (32 bytes). null on any failure. */
export async function openCompanyInviteSecret(recipientEd25519Seed: Uint8Array, sealed: SealedInvite): Promise<string | null> {
    if (!sealed || sealed.v !== 1) return null;
    let recipientXSec: Uint8Array;
    try {
        recipientXSec = ed25519.utils.toMontgomerySecret(recipientEd25519Seed);
    } catch {
        return null;
    }
    try {
        const plain = await openSealed(recipientXSec, sealed, HKDF_INFO);
        return plain && new TextDecoder().decode(plain);
    } finally {
        recipientXSec.fill(0);
    }
}

/**
 * Short human-verifiable fingerprint of the invitee's public key, shown to
 * BOTH parties so they can confirm out-of-band that the invite was sealed to
 * the right person (guards against a substituted/typo'd recipient key).
 * Six groups of four base32 chars over the first 15 bytes of SHA-256(pubkey).
 */
const B32 = "ABCDEFGHIJKLMNOPQRSTUVWXYZ234567";
export function inviteFingerprint(recipientEd25519PubHex: string): string | null {
    const edPub = edPubFromHex(recipientEd25519PubHex);
    if (!edPub) return null;
    const digest = sha256(edPub).slice(0, 15);
    let bits = 0;
    let value = 0;
    const chars: string[] = [];
    for (const byte of digest) {
        value = (value << 8) | byte;
        bits += 8;
        while (bits >= 5) {
            bits -= 5;
            chars.push(B32[(value >>> bits) & 31]);
        }
    }
    const groups: string[] = [];
    for (let i = 0; i < chars.length; i += 4) groups.push(chars.slice(i, i + 4).join(""));
    return groups.join("-");
}
