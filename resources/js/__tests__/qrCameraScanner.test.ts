import { flushPromises, mount } from '@vue/test-utils';
import { describe, expect, it, vi } from 'vitest';
import QrCameraScanner from '@/components/invoicing/QrCameraScanner.vue';

const camera = vi.hoisted(() => ({ asked: false, started: false, allow: () => {}, stop: vi.fn() }));
vi.mock('vue-i18n', async (original) => ({ ...(await original<typeof import('vue-i18n')>()), useI18n: () => ({ t: (key: string) => key }) }));
vi.mock('html5-qrcode', () => ({
  Html5QrcodeSupportedFormats: { QR_CODE: 0 },
  Html5Qrcode: class {
    static getCameras = async () => [];
    start = () => new Promise<void>((resolve) => { camera.asked = true; camera.allow = () => { camera.started = true; resolve(); }; });
    // The library refuses to stop a camera that is not running yet.
    stop = async () => { if (!camera.started) throw new Error('not running'); camera.stop(); };
    clear = () => {};
    getRunningTrackSettings = () => ({});
  },
}));

describe('QR camera scanner', () => {
  it('turns the camera off when the page is left while the permission is being asked for', async () => {
    const scanner = mount(QrCameraScanner);
    await scanner.get('button').trigger('click');
    await vi.waitFor(() => expect(camera.asked).toBe(true));
    scanner.unmount();
    expect(camera.stop).not.toHaveBeenCalled();
    camera.allow();
    await flushPromises();
    expect(camera.stop).toHaveBeenCalledTimes(1);
  });
});
