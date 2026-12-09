import { BrowserMultiFormatReader } from '@zxing/browser';

const dialog = document.getElementById('cameraScannerDialog');
const video = /** @type {HTMLVideoElement|null} */ (document.getElementById('cameraScannerVideo'));
const status = document.getElementById('cameraScannerStatus');
const deviceField = /** @type {HTMLElement|null} */ (document.querySelector('.camera-device-field'));
const deviceSelect = /** @type {HTMLSelectElement|null} */ (document.getElementById('cameraScannerDevice'));

let scannerControls = null;
let scannerReader = null;
let targetInputId = null;
let scanSession = 0;

function setStatus(message, kind = '') {
    if (!status) return;
    status.textContent = message;
    status.classList.toggle('is-error', kind === 'error');
    status.classList.toggle('is-success', kind === 'success');
}

function stopActiveCamera() {
    scannerControls?.stop();
    scannerControls = null;
    scannerReader?.reset();
    scannerReader = null;
    video?.srcObject?.getTracks().forEach((track) => track.stop());
    if (video) video.srcObject = null;
}

function closeScanner() {
    scanSession++;
    stopActiveCamera();
    targetInputId = null;
    if (deviceSelect) deviceSelect.replaceChildren();
    if (deviceField) deviceField.hidden = true;
}

function cameraErrorMessage(error) {
    if (error?.name === 'NotAllowedError' || error?.name === 'SecurityError') {
        return 'Camera access was denied. Allow camera permission in your browser and try again.';
    }
    if (error?.name === 'NotFoundError' || error?.name === 'OverconstrainedError') {
        return 'No usable camera was found on this device.';
    }
    if (error?.name === 'NotReadableError') {
        return 'The camera is already in use by another app. Close it and try again.';
    }
    return 'Could not start the camera. Use a handheld scanner or enter the SKU instead.';
}

async function startCamera(deviceId = '') {
    if (!dialog?.open || !video || !navigator.mediaDevices?.getUserMedia) {
        setStatus('Camera scanning is unavailable in this browser. Use a handheld scanner or enter the SKU.', 'error');
        return;
    }
    if (!window.isSecureContext) {
        setStatus('Camera access requires HTTPS or localhost.', 'error');
        return;
    }

    const session = ++scanSession;
    stopActiveCamera();
    setStatus('Requesting camera access…');

    let permissionStream = null;
    try {
        permissionStream = await navigator.mediaDevices.getUserMedia({
            audio: false,
            video: { facingMode: { ideal: 'environment' } },
        });
        if (session !== scanSession || !dialog.open) return;

        const devices = await BrowserMultiFormatReader.listVideoInputDevices();
        if (session !== scanSession || !dialog.open) return;
        if (!devices.length) throw new DOMException('No camera devices found.', 'NotFoundError');

        const preferred = devices.find((device) => /back|rear|environment/i.test(device.label)) || devices[0];
        const selectedId = deviceId || preferred.deviceId;
        if (deviceSelect) {
            deviceSelect.replaceChildren(...devices.map((device) => {
                const option = document.createElement('option');
                option.value = device.deviceId;
                option.textContent = device.label || 'Camera';
                return option;
            }));
            deviceSelect.value = selectedId;
            if (deviceField) deviceField.hidden = devices.length < 2;
        }

        permissionStream.getTracks().forEach((track) => track.stop());
        permissionStream = null;

        const reader = new BrowserMultiFormatReader();
        const controls = await reader.decodeFromVideoDevice(selectedId, video, (result) => {
            if (!result || session !== scanSession || !dialog.open) return;
            const input = targetInputId ? document.getElementById(targetInputId) : null;
            if (!input) {
                setStatus('The scan field is no longer available. Close the scanner and try again.', 'error');
                return;
            }

            input.value = result.getText();
            input.dispatchEvent(new KeyboardEvent('keydown', { key: 'Enter', bubbles: true }));
            setStatus('Barcode scanned.', 'success');
            dialog.close();
        });
        if (session !== scanSession || !dialog.open) {
            controls.stop();
            reader.reset();
            return;
        }

        scannerReader = reader;
        scannerControls = controls;
        setStatus('Camera ready. Hold the barcode inside the frame.');
    } catch (error) {
        if (session === scanSession && dialog.open) {
            setStatus(cameraErrorMessage(error), 'error');
        }
    } finally {
        permissionStream?.getTracks().forEach((track) => track.stop());
    }
}

document.querySelectorAll('[data-open-camera]').forEach((button) => {
    button.addEventListener('click', () => {
        if (!dialog) return;
        targetInputId = button.getAttribute('data-camera-target');
        setStatus('Allow camera access and hold a barcode inside the frame.');
        dialog.showModal();
        void startCamera();
    });
});

document.getElementById('closeCameraScanner')?.addEventListener('click', () => dialog?.close());
document.getElementById('cancelCameraScanner')?.addEventListener('click', () => dialog?.close());
deviceSelect?.addEventListener('change', () => void startCamera(deviceSelect.value));
dialog?.addEventListener('close', closeScanner);
document.addEventListener('visibilitychange', () => {
    if (document.hidden && dialog?.open) dialog.close();
});
window.addEventListener('pagehide', closeScanner);
