import './bootstrap';
import Alpine from 'alpinejs';
import roomBookingDashboard from './room-booking-dashboard';
import sidangTaPlottingRooms from './sidang-ta-plotting-rooms';
import graduationWizard from './graduation-wizard';
import sidangTaWizard, { sidangTaUpload, sidangTaDocumentPreview, sidangTaPeriodCountdown, sidangTaConfirmation } from './sidang-ta-wizard';
import kerjaPraktikReview from './kerja-praktik-review';

window.Alpine = Alpine;
Alpine.data('roomBookingDashboard', roomBookingDashboard);
Alpine.data('sidangTaPlottingRooms', sidangTaPlottingRooms);
Alpine.data('graduationWizard', graduationWizard);
Alpine.data('sidangTaWizard', sidangTaWizard);
Alpine.data('sidangTaConfirmation', sidangTaConfirmation);
Alpine.data('sidangTaPeriodCountdown', sidangTaPeriodCountdown);
Alpine.data('sidangTaUpload', sidangTaUpload);
Alpine.data('sidangTaDocumentPreview', sidangTaDocumentPreview);
Alpine.data('kerjaPraktikReview', kerjaPraktikReview);
Alpine.start();
