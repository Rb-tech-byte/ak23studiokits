import React, { useState, useRef, useEffect } from 'react';
import { Video, Square, Play, RotateCcw, Check, AlertCircle, Camera } from 'lucide-react';

interface VideoRecorderProps {
    onVideoRecorded: (file: File) => void;
    onCancel: () => void;
}

export function VideoRecorder({ onVideoRecorded, onCancel }: VideoRecorderProps) {
    const [stream, setStream] = useState<MediaStream | null>(null);
    const [recording, setRecording] = useState(false);
    const [recordedBlob, setRecordedBlob] = useState<Blob | null>(null);
    const [previewUrl, setPreviewUrl] = useState<string | null>(null);
    const [recordingTime, setRecordingTime] = useState(0);
    const [permissionError, setPermissionError] = useState<string | null>(null);

    const videoLiveRef = useRef<HTMLVideoElement | null>(null);
    const mediaRecorderRef = useRef<MediaRecorder | null>(null);
    const chunksRef = useRef<Blob[]>([]);
    const timerRef = useRef<number | null>(null);

    const MAX_VIDEO_SIZE = 5 * 1024 * 1024; // 5 MB Limit
    const MAX_RECORD_SECONDS = 30;          // 30s recording keeps video well under 5MB

    // Initialize camera stream
    useEffect(() => {
        let activeStream: MediaStream | null = null;
        async function startCamera() {
            try {
                const s = await navigator.mediaDevices.getUserMedia({
                    video: { width: { ideal: 1280 }, height: { ideal: 720 }, frameRate: { ideal: 24 }, facingMode: 'user' },
                    audio: true,
                });
                activeStream = s;
                setStream(s);
                if (videoLiveRef.current) {
                    videoLiveRef.current.srcObject = s;
                }
            } catch (err) {
                setPermissionError('Camera or microphone permission denied. Please allow access or upload a video file instead.');
            }
        }
        startCamera();

        return () => {
            if (activeStream) {
                activeStream.getTracks().forEach((track) => track.stop());
            }
            if (timerRef.current) clearInterval(timerRef.current);
        };
    }, []);

    const startRecording = () => {
        if (!stream) return;
        chunksRef.current = [];
        setRecordingTime(0);
        setPermissionError(null);

        try {
            const mimeType = MediaRecorder.isTypeSupported('video/webm;codecs=vp8,opus')
                ? 'video/webm;codecs=vp8,opus'
                : MediaRecorder.isTypeSupported('video/webm')
                ? 'video/webm'
                : 'video/mp4';

            const recorder = new MediaRecorder(stream, { 
                mimeType,
                videoBitsPerSecond: 1000000 // 1 Mbps for compact file size under 5MB
            });

            recorder.ondataavailable = (e) => {
                if (e.data.size > 0) chunksRef.current.push(e.data);
            };
            recorder.onstop = () => {
                const blob = new Blob(chunksRef.current, { type: mimeType });
                if (blob.size > MAX_VIDEO_SIZE) {
                    setPermissionError(`Recorded video is ${(blob.size / (1024 * 1024)).toFixed(1)}MB, which exceeds the 5MB limit. Please record a shorter 10-20s clip.`);
                    setRecordedBlob(null);
                    setPreviewUrl(null);
                    return;
                }
                setRecordedBlob(blob);
                setPreviewUrl(URL.createObjectURL(blob));
            };

            recorder.start(250);
            mediaRecorderRef.current = recorder;
            setRecording(true);

            timerRef.current = window.setInterval(() => {
                setRecordingTime((prev) => {
                    if (prev >= MAX_RECORD_SECONDS) {
                        stopRecording();
                        return MAX_RECORD_SECONDS;
                    }
                    return prev + 1;
                });
            }, 1000);
        } catch (e) {
            setPermissionError('Failed to initialize video recording on this device.');
        }
    };

    const stopRecording = () => {
        if (mediaRecorderRef.current && recording) {
            mediaRecorderRef.current.stop();
            setRecording(false);
            if (timerRef.current) clearInterval(timerRef.current);
        }
    };

    const handleRetake = () => {
        if (previewUrl) URL.revokeObjectURL(previewUrl);
        setRecordedBlob(null);
        setPreviewUrl(null);
        setRecordingTime(0);
        setPermissionError(null);
        if (stream && videoLiveRef.current) {
            videoLiveRef.current.srcObject = stream;
        }
    };

    const handleConfirm = () => {
        if (!recordedBlob) return;
        if (recordedBlob.size > MAX_VIDEO_SIZE) {
            setPermissionError(`Video is ${(recordedBlob.size / (1024 * 1024)).toFixed(1)}MB (Exceeds 5MB limit). Please record a shorter clip.`);
            return;
        }
        const file = new File([recordedBlob], `review_video_${Date.now()}.webm`, { type: recordedBlob.type || 'video/webm' });
        onVideoRecorded(file);
    };

    const formatTime = (secs: number) => {
        const m = Math.floor(secs / 60);
        const s = secs % 60;
        return `${m}:${s < 10 ? '0' : ''}${s}`;
    };

    if (permissionError) {
        return (
            <div className="p-4 rounded-2xl bg-red-500/10 border border-red-500/20 text-center space-y-3">
                <AlertCircle className="w-8 h-8 text-red-400 mx-auto" />
                <p className="text-sm text-red-300">{permissionError}</p>
                <button
                    type="button"
                    onClick={onCancel}
                    className="px-4 py-2 rounded-xl bg-white/10 text-white text-xs font-bold hover:bg-white/20 transition-all"
                >
                    Back to File Upload
                </button>
            </div>
        );
    }

    return (
        <div className="space-y-4">
            <div className="relative w-full aspect-video bg-black rounded-2xl overflow-hidden border border-white/10 flex items-center justify-center">
                {previewUrl ? (
                    <video src={previewUrl} controls className="w-full h-full object-contain" autoPlay playsInline />
                ) : (
                    <video ref={videoLiveRef} autoPlay playsInline muted className="w-full h-full object-cover mirror" />
                )}

                {/* Recording indicator */}
                {recording && (
                    <div className="absolute top-3 left-3 flex items-center gap-2 px-3 py-1 rounded-full bg-red-600/90 text-white text-xs font-bold backdrop-blur-sm animate-pulse">
                        <span className="w-2 h-2 rounded-full bg-white" />
                        REC {formatTime(recordingTime)} / 0:30 (Max 5MB)
                    </div>
                )}
            </div>

            {/* Controls */}
            <div className="flex items-center justify-between gap-3">
                <button
                    type="button"
                    onClick={onCancel}
                    className="px-4 py-2.5 rounded-xl border border-border text-muted-foreground hover:text-foreground hover:bg-secondary text-xs font-bold transition-all"
                >
                    Cancel
                </button>

                <div className="flex items-center gap-3">
                    {!previewUrl ? (
                        !recording ? (
                            <button
                                type="button"
                                onClick={startRecording}
                                className="flex items-center gap-2 px-6 py-2.5 rounded-xl bg-red-500 hover:bg-red-600 text-white text-xs font-bold transition-all shadow-lg active:scale-95 cursor-pointer"
                            >
                                <Camera className="w-4 h-4" />
                                Start Recording
                            </button>
                        ) : (
                            <button
                                type="button"
                                onClick={stopRecording}
                                className="flex items-center gap-2 px-6 py-2.5 rounded-xl bg-red-600 text-white text-xs font-bold transition-all shadow-lg animate-pulse active:scale-95 cursor-pointer"
                            >
                                <Square className="w-4 h-4 fill-white" />
                                Stop Recording
                            </button>
                        )
                    ) : (
                        <>
                            <button
                                type="button"
                                onClick={handleRetake}
                                className="flex items-center gap-1.5 px-4 py-2.5 rounded-xl bg-secondary border border-border hover:bg-secondary/80 text-foreground text-xs font-bold transition-all cursor-pointer"
                            >
                                <RotateCcw className="w-3.5 h-3.5" />
                                Retake
                            </button>
                            <button
                                type="button"
                                onClick={handleConfirm}
                                className="flex items-center gap-1.5 px-5 py-2.5 rounded-xl bg-[#FBB034] text-black text-xs font-bold hover:bg-[#FBB034]/90 transition-all shadow-lg cursor-pointer"
                            >
                                <Check className="w-4 h-4" />
                                Use Recorded Video
                            </button>
                        </>
                    )}
                </div>
            </div>
        </div>
    );
}
