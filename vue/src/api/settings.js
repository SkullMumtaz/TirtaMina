import { http } from './http';

export const speciesApi = {
  list(options = {}) {
    return http.get('/species', options);
  },

  getThresholds(speciesId, options = {}) {
    return http.get(`/species/${speciesId}/thresholds`, options);
  },

  updateThresholds(speciesId, payload, options = {}) {
    return http.put(`/species/${speciesId}/thresholds`, payload, options);
  },
};

export const devicesApi = {
  list(options = {}) {
    return http.get('/devices', options);
  },

  create(payload, options = {}) {
    return http.post('/devices', payload, options);
  },

  rotateToken(deviceId, options = {}) {
    return http.post(`/devices/${deviceId}/rotate-token`, {}, options);
  },
};

export const usersApi = {
  list(options = {}) {
    return http.get('/users', options);
  },

  create(payload, options = {}) {
    return http.post('/users', payload, options);
  },

  update(userId, payload, options = {}) {
    return http.patch(`/users/${userId}`, payload, options);
  },

  remove(userId, options = {}) {
    return http.delete(`/users/${userId}`, options);
  },
};
