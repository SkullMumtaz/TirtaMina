import { buildQuery, http } from './http';

export const controlApi = {
  getActuators(pondId, options = {}) {
    return http.get(`/ponds/${pondId}/actuators`, options);
  },

  updateActuator(pondId, type, payload, options = {}) {
    return http.patch(`/ponds/${pondId}/actuators/${type}`, payload, options);
  },

  sendActuatorCommand(pondId, type, action, options = {}) {
    return http.post(`/ponds/${pondId}/actuators/${type}/command`, { action }, options);
  },

  sendFeed(pondId, durationS, options = {}) {
    return http.post(`/ponds/${pondId}/feed`, { duration_s: durationS }, options);
  },

  calibrateFeeder(pondId, payload, options = {}) {
    return http.post(`/ponds/${pondId}/feeder/calibration`, payload, options);
  },

  getCommand(commandId, options = {}) {
    return http.get(`/commands/${commandId}`, options);
  },

  getActivity(pondId, params = {}, options = {}) {
    return http.get(`/ponds/${pondId}/activity${buildQuery(params)}`, options);
  },

  getFeedLogs(pondId, params = {}, options = {}) {
    return http.get(`/ponds/${pondId}/feed-logs${buildQuery(params)}`, options);
  },

  listFeedSchedules(pondId, options = {}) {
    return http.get(`/ponds/${pondId}/feed-schedules`, options);
  },

  createFeedSchedule(pondId, payload, options = {}) {
    return http.post(`/ponds/${pondId}/feed-schedules`, payload, options);
  },

  updateFeedSchedule(pondId, scheduleId, payload, options = {}) {
    return http.patch(`/ponds/${pondId}/feed-schedules/${scheduleId}`, payload, options);
  },

  deleteFeedSchedule(pondId, scheduleId, options = {}) {
    return http.delete(`/ponds/${pondId}/feed-schedules/${scheduleId}`, options);
  },
};
