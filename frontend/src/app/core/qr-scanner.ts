/** Uruchomiony skaner; `stop()` wyłącza kamerę. */
export interface QrScanner {
  stop(): void;
}

interface BarcodeDetectorLike {
  detect(source: CanvasImageSource): Promise<{ rawValue: string }[]>;
}

/**
 * Skanuje kody QR z tylnej kamery do podanego <video>. Najpierw natywny BarcodeDetector (Chrome na Androidzie),
 * a gdy go brak (Safari, Firefox), biblioteka @zxing/browser ładowana dopiero wtedy.
 * Ten sam kod odczytany kilka razy z rzędu zgłaszamy raz (do zmiany kodu albo 3 s przerwy).
 * Rzuca wyjątek, gdy przeglądarka nie ma kamery albo użytkownik nie dał zgody.
 */
export async function startQrScanner(video: HTMLVideoElement, onCode: (code: string) => void): Promise<QrScanner> {
  if (!navigator.mediaDevices?.getUserMedia) throw new Error('no-camera');
  const stream = await navigator.mediaDevices.getUserMedia({ video: { facingMode: { ideal: 'environment' } }, audio: false });

  let last = '';
  let lastAt = 0;
  const report = (code: string) => {
    const now = Date.now();
    if (code === last && now - lastAt < 3000) return;
    last = code;
    lastAt = now;
    onCode(code);
  };
  const stopStream = () => stream.getTracks().forEach((t) => t.stop());

  const Detector = (globalThis as { BarcodeDetector?: new (o: object) => BarcodeDetectorLike }).BarcodeDetector;
  if (Detector) {
    video.srcObject = stream;
    video.setAttribute('playsinline', 'true');
    await video.play();
    const detector = new Detector({ formats: ['qr_code'] });
    let active = true;
    const loop = async () => {
      if (!active) return;
      try {
        const codes = await detector.detect(video);
        if (codes[0]?.rawValue) report(codes[0].rawValue);
      } catch {
        // pojedyncza klatka bez obrazu, próbujemy dalej
      }
      if (active) setTimeout(loop, 250);
    };
    void loop();
    return {
      stop: () => {
        active = false;
        stopStream();
        video.srcObject = null;
      },
    };
  }

  try {
    const { BrowserQRCodeReader } = await import('@zxing/browser');
    const controls = await new BrowserQRCodeReader().decodeFromStream(stream, video, (result) => {
      if (result) report(result.getText());
    });
    return {
      stop: () => {
        controls.stop();
        stopStream();
      },
    };
  } catch (err) {
    stopStream();
    throw err;
  }
}
